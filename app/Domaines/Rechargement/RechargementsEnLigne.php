<?php

namespace App\Domaines\Rechargement;

use App\Domaines\Annuaire\BlocageNegatss;
use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Exceptions\OperationRefusee;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\Montant;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Caisse\BuquageRefuse;
use App\Domaines\Caisse\Buqueur;
use App\Domaines\Historique\Historique;
use App\Domaines\Notifications\Avis;
use App\Domaines\Notifications\TypeNotification;
use App\Domaines\Pians\Pians;
use App\Domaines\Reglages\Reglages;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;
use Throwable;

/**
 * Le rechargement en ligne par HelloAsso (étape 7), compte Asso seulement
 * (jamais de CB sur le compte MP).
 *
 * 1. `demarrer` : on note le paiement voulu (montant fixé ICI, côté serveur),
 *    puis HelloAsso nous donne un lien de paiement.
 * 2. Le PG paie chez HelloAsso.
 * 3. `verifier` : on RELIT le paiement chez HelloAsso, avec nos identifiants,
 *    et on ne crédite que si tout correspond (notre référence, l'organisation,
 *    le montant, un paiement autorisé). C'est le seul chemin vers un crédit.
 *    Trois choses le déclenchent : le retour du PG, la notification de
 *    HelloAsso, et la tâche planifiée de rattrapage. Le contenu d'une
 *    notification n'est jamais cru : il dit seulement « va relire ».
 *
 * Un paiement = un crédit : la ligne est verrouillée pendant le crédit, le
 * mouvement reprend l'uuid de la ligne (le Journal n'enregistre qu'une fois
 * un même uuid) et les colonnes de la table sont uniques.
 */
class RechargementsEnLigne
{
    /** Le seul état de paiement HelloAsso qui crédite. */
    private const PAIEMENT_AUTORISE = 'Authorized';

    public function __construct(
        private HelloAsso $helloAsso,
        private Journal $journal,
        private BlocageNegatss $blocage,
    ) {}

    /** Le rechargement en ligne est-il ouvert (réglage allumé et HelloAsso rempli) ? */
    public function ouvert(): bool
    {
        return (int) Reglages::valeur('rechargement.helloasso_actif') === 1 && $this->helloAsso->estConfigure();
    }

    /**
     * Le bouton « Recharger mon compte » de l'accueil est-il utilisable ? Oui tant
     * que le solde Asso ne dépasse pas rechargement.bouton_accueil_max_centimes.
     */
    public function boutonAccueilActif(int $soldeAsso): bool
    {
        return $soldeAsso <= (int) Reglages::valeur('rechargement.bouton_accueil_max_centimes');
    }

    /**
     * La caisse de ce bar peut-elle afficher un QR code de paiement ? (Réglage
     * rechargement.qr_caisse_actif, rechargement en ligne ouvert, bar du compte
     * Asso : l'argent HelloAsso ne va qu'au compte Asso.)
     */
    public function qrEnCaisseOuvert(Pians $bar): bool
    {
        return (int) Reglages::valeur('rechargement.qr_caisse_actif') === 1 && $bar->entite === Entite::Asso && $this->ouvert();
    }

    /**
     * Le serveur renonce à un QR code affiché (le client a changé d'avis).
     * Un paiement fait quand même est crédité par la tâche de rattrapage.
     */
    public function abandonner(RechargementEnLigne $rechargement, Pg $auteur): void
    {
        if ($rechargement->statut !== StatutRechargementEnLigne::EnAttente || ! $this->marquerAbandonne($rechargement)) {
            return;
        }
        Historique::noter('rechargement.en_ligne_abandonne', $rechargement->pg, ['rechargement' => $rechargement->id], $auteur->id);
    }

    /**
     * Passe « abandonné » un paiement ENCORE en attente dans la base, et
     * seulement lui : si le retour du payeur ou la notification l'a crédité
     * entre-temps (la ligne lue ici est alors périmée), il reste « payé ».
     *
     * @return bool true s'il a été abandonné
     */
    private function marquerAbandonne(RechargementEnLigne $rechargement): bool
    {
        $abandonne = RechargementEnLigne::query()->whereKey($rechargement->id)
            ->where('statut', StatutRechargementEnLigne::EnAttente->value)
            ->update(['statut' => StatutRechargementEnLigne::Abandonne->value, 'abandonne_le' => now()]) === 1;
        $rechargement->refresh();

        return $abandonne;
    }

    /**
     * Ouvre un paiement HelloAsso pour recharger le compte Asso d'un PG.
     *
     * @throws RechargementRefuse
     */
    public function demarrer(Pg $pg, int $centimes, string $origine = RechargementEnLigne::ORIGINE_COMPTE, ?Pg $serveur = null, ?Pians $pians = null, ?array $panier = null): RechargementEnLigne
    {
        if (! $this->ouvert()) {
            throw new RechargementRefuse('Le rechargement en ligne est fermé pour l’instant.');
        }
        if ($origine !== RechargementEnLigne::ORIGINE_COMPTE && (! $pians || ! $serveur || ! $this->qrEnCaisseOuvert($pians))) {
            throw new RechargementRefuse('Le QR code de paiement n’est pas ouvert pour ce bar.');
        }
        $dePassage = $origine === RechargementEnLigne::ORIGINE_PASSAGE;
        if (! $dePassage && ($pg->anonymise_le !== null || $pg->etat === EtatCompte::Archive)) {
            throw new RechargementRefuse('Ce compte ne peut plus être rechargé.');
        }
        if (! $this->journal->aUnCompte(Entite::Asso, $pg->id)) {
            throw new RechargementRefuse('Ce PG n’a pas de compte Asso.');
        }

        $min = $origine === RechargementEnLigne::ORIGINE_PASSAGE ? 1 : (int) Reglages::valeur('rechargement.en_ligne_min_centimes');
        $max = (int) Reglages::valeur('rechargement.en_ligne_max_centimes');
        if ($centimes < $min || $centimes > $max) {
            throw new RechargementRefuse('Le montant doit être entre '.Montant::formater($min).' et '.Montant::formater($max).'.');
        }

        // Le client de passage est partagé : la limite se compte par serveur, avec son propre réglage
        // (un soir de gala, un serveur en affiche bien plus qu'un PG ne se recharge).
        $parHeure = (int) Reglages::valeur($dePassage ? 'rechargement.qr_sans_compte_par_heure' : 'rechargement.en_ligne_essais_par_heure');
        $cleLimite = 'rechargement-en-ligne:'.($dePassage ? 'passage-'.$serveur?->id : $pg->id);
        if (RateLimiter::tooManyAttempts($cleLimite, $parHeure)) {
            throw new RechargementRefuse($dePassage
                ? "Tu as affiché $parHeure QR codes en une heure, le maximum : attends un peu, ou un admin monte la limite dans les Réglages du site."
                : 'Trop de paiements commencés en une heure : réessaie un peu plus tard.');
        }
        RateLimiter::hit($cleLimite, 3600);

        $rechargement = RechargementEnLigne::create([
            'uuid' => (string) Str::uuid(),
            'pg_id' => $pg->id,
            'montant_centimes' => $centimes,
            'panier' => $panier,
            'origine' => $origine,
            'demande_par_pg_id' => $serveur?->id,
            'pians_id' => $pians?->id,
            'organisation' => $this->helloAsso->organisation(),
            'bac_a_sable' => $this->helloAsso->bacASable(),
            'statut' => StatutRechargementEnLigne::EnAttente,
        ]);

        $retour = route('recharger.retour', $rechargement);
        $echec = route('recharger.echec', $rechargement);

        try {
            $paiement = $this->helloAsso->creerPaiement(
                $rechargement->organisation,
                $rechargement->bac_a_sable,
                $centimes,
                $origine === RechargementEnLigne::ORIGINE_PASSAGE ? 'Conso au bar' : 'Rechargement du compte MyTBK',
                $rechargement->uuid,
                $retour,
                $echec,
                $echec,
            );
        } catch (HelloAssoIndisponible $e) {
            $rechargement->update(['statut' => StatutRechargementEnLigne::Abandonne, 'abandonne_le' => now()]);
            Log::warning('HelloAsso : paiement non créé', ['rechargement' => $rechargement->id, 'raison' => $e->getMessage()]);

            throw new RechargementRefuse('HelloAsso ne répond pas pour l’instant : réessaie dans un moment, ou recharge au bar.');
        }

        $rechargement->update(['checkout_intent_id' => $paiement['id'], 'lien_paiement' => $paiement['lien']]);

        Historique::noter('rechargement.en_ligne_commence', $pg, ['centimes' => $centimes, 'origine' => $origine, 'organisation' => $rechargement->organisation], $serveur?->id ?? $pg->id);

        return $rechargement;
    }

    /**
     * Un client sans compte paie sa conso par QR code : le paiement crédite le
     * « client de passage », puis le panier est buqué sur ce compte (voir
     * `solderPassage`). Le total est recalculé ICI aux prix du bar.
     *
     * @param  list<array{id: int, qte: int}>  $panier
     *
     * @throws RechargementRefuse
     */
    public function demarrerPassage(Pians $bar, array $panier, Pg $serveur): RechargementEnLigne
    {
        try {
            $total = app(Buqueur::class)->total($bar, $panier);
        } catch (BuquageRefuse $e) {
            throw new RechargementRefuse($e->getMessage());
        }

        $lignes = [];
        foreach ($panier as $ligne) {
            $id = (int) ($ligne['id'] ?? 0);
            $qte = (int) ($ligne['qte'] ?? 0);
            if ($id > 0 && $qte > 0) {
                $lignes[] = ['id' => $id, 'qte' => $qte];
            }
        }

        return $this->demarrer(app(ClientDePassage::class)->pg(), $total, RechargementEnLigne::ORIGINE_PASSAGE, $serveur, $bar, $lignes);
    }

    /**
     * Buque le panier d'un paiement « de passage » déjà crédité. Sans danger
     * à répéter : le buquage reprend l'uuid du paiement. Si la caisse refuse
     * (le serveur n'a plus le droit, une conso n'est plus en vente…), l'argent
     * reste sur le client de passage et l'historique le dit.
     */
    private function solderPassage(RechargementEnLigne $rechargement): void
    {
        if ($rechargement->origine !== RechargementEnLigne::ORIGINE_PASSAGE || ! $rechargement->estPaye() || $rechargement->buquage_id !== null) {
            return;
        }

        $bar = Pians::find($rechargement->pians_id);
        $serveur = Pg::find($rechargement->demande_par_pg_id);

        try {
            $buquage = app(Buqueur::class)->buquer($bar, $rechargement->pg, $rechargement->panier ?? [], $serveur, null, Uuid::uuid5(Uuid::NAMESPACE_URL, 'mytbk-passage:'.$rechargement->uuid)->toString());
        } catch (BuquageRefuse|OperationRefusee $e) {
            Historique::noter('rechargement.passage_non_buque', $rechargement->pg, ['rechargement' => $rechargement->id, 'raison' => $e->getMessage()], null);
            Log::warning('Conso payée par QR non buquée', ['rechargement' => $rechargement->id, 'raison' => $e->getMessage()]);

            return;
        }

        $rechargement->update(['buquage_id' => $buquage->id]);
    }

    /**
     * Relit le paiement chez HelloAsso et crédite le compte s'il est payé.
     * Sans effet sur un rechargement déjà crédité. Ne lève pas d'exception :
     * si HelloAsso ne répond pas, on réessaiera (retour, notification, tâche).
     */
    public function verifier(RechargementEnLigne $rechargement): RechargementEnLigne
    {
        if ($rechargement->estPaye()) {
            $this->solderPassage($rechargement);

            return $rechargement;
        }
        if ($rechargement->checkout_intent_id === null) {
            return $rechargement;
        }

        try {
            $paiement = $this->helloAsso->lirePaiement($rechargement->organisation, $rechargement->bac_a_sable, $rechargement->checkout_intent_id);
        } catch (HelloAssoIndisponible $e) {
            Log::warning('HelloAsso : paiement non relu', ['rechargement' => $rechargement->id, 'raison' => $e->getMessage()]);

            return $rechargement;
        }

        $rechargement->update(['verifie_le' => now()]);
        $commandeId = $this->commandePayee($rechargement, $paiement);
        if ($commandeId === null) {
            return $rechargement;
        }

        $credite = DB::transaction(function () use ($rechargement, $commandeId) {
            $ligne = RechargementEnLigne::query()->lockForUpdate()->findOrFail($rechargement->id);
            if ($ligne->estPaye()) {
                return false;
            }

            $mouvement = $this->journal->enregistrer(new NouvelleEcriture(
                entite: Entite::Asso,
                pgId: $ligne->pg_id,
                type: TypeMouvement::RechargeCb,
                montantCentimes: $ligne->montant_centimes,
                canal: Canal::Prestataire,
                operateurPgId: $ligne->demande_par_pg_id,
                motif: 'HelloAsso : commande n° '.$commandeId.($ligne->origine === RechargementEnLigne::ORIGINE_CAISSE ? ' (QR code en caisse)' : '').($ligne->origine === RechargementEnLigne::ORIGINE_PASSAGE ? ' (conso payée par QR code, sans compte)' : ''),
                uuid: $ligne->uuid,
            ));

            $ligne->update([
                'statut' => StatutRechargementEnLigne::Paye,
                'commande_helloasso_id' => $commandeId,
                'mouvement_id' => $mouvement->id,
                'paye_le' => now(),
            ]);

            return true;
        });

        $rechargement->refresh();

        if ($credite) {
            $pg = $rechargement->pg;
            Historique::noter('rechargement.en_ligne_paye', $pg, ['centimes' => $rechargement->montant_centimes, 'commande_helloasso' => $commandeId, 'origine' => $rechargement->origine], null);
            if ($rechargement->origine !== RechargementEnLigne::ORIGINE_PASSAGE) {
                $pg->notify(new Avis(TypeNotification::Recharge, 'Compte rechargé', 'Ton compte Asso a été rechargé de '.Montant::formater($rechargement->montant_centimes).' (paiement en ligne).', route('accueil')));
            }
            $this->blocage->leverPour($pg);
            $this->solderPassage($rechargement);
        }

        return $rechargement;
    }

    /**
     * Une notification de HelloAsso : on y cherche seulement QUEL paiement
     * relire (notre référence, ou le numéro du paiement), puis on le relit.
     * Rien d'autre dans la notification n'est utilisé.
     *
     * @param  array<string, mixed>  $notification
     */
    public function depuisNotification(array $notification): ?RechargementEnLigne
    {
        $reference = $this->referenceDansMetadata($notification['metadata'] ?? null);
        $donnees = is_array($notification['data'] ?? null) ? $notification['data'] : [];
        $intentId = $donnees['checkoutIntentId'] ?? ($donnees['order']['checkoutIntentId'] ?? null);

        $requete = RechargementEnLigne::query()->where('statut', '!=', StatutRechargementEnLigne::Paye->value);
        if ($reference !== null && Str::isUuid($reference)) {
            $rechargement = $requete->where('uuid', $reference)->first();
        } elseif (is_int($intentId) || (is_string($intentId) && ctype_digit($intentId))) {
            $rechargement = $requete->where('checkout_intent_id', (int) $intentId)->first();
        } else {
            return null;
        }

        return $rechargement ? $this->verifier($rechargement) : null;
    }

    /**
     * La tâche de rattrapage : relit les paiements en attente (une
     * notification a pu se perdre) et marque « abandonné » ceux qui ont passé
     * le délai. Un abandon récent est encore relu pendant un jour. Un paiement
     * qui lève une erreur est signalé (journal du serveur) sans arrêter les autres.
     *
     * @return array{credites: int, abandonnes: int}
     */
    public function rattraper(): array
    {
        $credites = 0;
        $abandonnes = 0;
        $limite = now()->subMinutes((int) Reglages::valeur('rechargement.en_ligne_expiration_minutes'));

        RechargementEnLigne::query()
            ->whereNotNull('checkout_intent_id')
            ->where(fn ($q) => $q->where('statut', StatutRechargementEnLigne::EnAttente->value)
                ->orWhere(fn ($q) => $q->where('statut', StatutRechargementEnLigne::Abandonne->value)->where('created_at', '>=', now()->subDay())))
            ->orderBy('id')
            ->each(function (RechargementEnLigne $r) use (&$credites, &$abandonnes, $limite) {
                try {
                    $r = $this->verifier($r);
                } catch (Throwable $e) {
                    // Un paiement qui plante (compte disparu…) ne doit pas
                    // empêcher de relire tous les suivants : on le signale et on continue.
                    report($e);

                    return;
                }
                if ($r->estPaye()) {
                    $credites++;
                } elseif ($r->statut === StatutRechargementEnLigne::EnAttente && $r->created_at->lt($limite) && $this->marquerAbandonne($r)) {
                    $abandonnes++;
                }
            });

        return ['credites' => $credites, 'abandonnes' => $abandonnes];
    }

    /** HelloAsso garde un lien de paiement valable 15 minutes (leur documentation). */
    public const VALIDITE_DU_LIEN_MINUTES = 15;

    /** Le PG peut-il retourner payer sur le même lien ? */
    public function peutReprendre(RechargementEnLigne $rechargement): bool
    {
        return $rechargement->statut === StatutRechargementEnLigne::EnAttente
            && $rechargement->lien_paiement !== null
            && HelloAsso::lienDeConfiance($rechargement->lien_paiement)
            && $rechargement->created_at->gt(now()->subMinutes(self::VALIDITE_DU_LIEN_MINUTES));
    }

    /**
     * Le PG annule un paiement pas terminé. On le relit d'abord chez HelloAsso :
     * s'il est déjà payé, il est crédité et n'est pas annulé.
     */
    public function annulerParLePg(RechargementEnLigne $rechargement, Pg $pg): void
    {
        $this->abandonner($this->verifier($rechargement), $pg);
    }

    /**
     * Les derniers rechargements en ligne d'un PG, sans ceux qui sont annulés
     * ou abandonnés (un paiement arrivé quand même les fait réapparaître payés).
     *
     * @return Collection<int, RechargementEnLigne>
     */
    public function derniersDe(Pg $pg, int $nombre = 10): Collection
    {
        return RechargementEnLigne::query()->where('pg_id', $pg->id)
            ->where('statut', '!=', StatutRechargementEnLigne::Abandonne->value)
            ->orderByDesc('id')->limit($nombre)->get();
    }

    /**
     * Le numéro de la commande HelloAsso qui a payé ce rechargement, ou null
     * si le paiement relu ne correspond pas en tout point.
     *
     * @param  array<string, mixed>  $paiement
     */
    private function commandePayee(RechargementEnLigne $rechargement, array $paiement): ?int
    {
        $anomalie = function (string $raison) use ($rechargement): null {
            // Notée une fois par jour (la tâche de rattrapage relit toutes les 5 minutes).
            if (Cache::add('rechargement.anomalie.'.$rechargement->id.'.'.md5($raison), true, now()->addDay())) {
                Historique::noter('rechargement.en_ligne_anomalie', $rechargement->pg, ['rechargement' => $rechargement->id, 'raison' => $raison], null);
                Log::warning('HelloAsso : paiement non crédité', ['rechargement' => $rechargement->id, 'raison' => $raison]);
            }

            return null;
        };

        if ((int) ($paiement['id'] ?? 0) !== $rechargement->checkout_intent_id) {
            return $anomalie('numéro de paiement différent');
        }
        if ($this->referenceDansMetadata($paiement['metadata'] ?? null) !== $rechargement->uuid) {
            return $anomalie('référence MyTBK absente ou différente');
        }

        $commande = $paiement['order'] ?? null;
        if (! is_array($commande)) {
            // Pas encore payé (ou paiement refusé) : rien d'anormal.
            return null;
        }

        $organisation = $commande['organizationSlug'] ?? null;
        if ($organisation !== null && mb_strtolower((string) $organisation) !== $rechargement->organisation) {
            return $anomalie('organisation différente');
        }

        $autorise = 0;
        foreach (is_array($commande['payments'] ?? null) ? $commande['payments'] : [] as $p) {
            if (is_array($p) && ($p['state'] ?? null) === self::PAIEMENT_AUTORISE) {
                $autorise += (int) ($p['amount'] ?? 0);
            }
        }
        $total = (int) ($commande['amount']['total'] ?? 0);

        // La contribution volontaire à HelloAsso peut s'ajouter : on exige AU
        // MOINS notre montant, et on ne crédite jamais que notre montant.
        if ($autorise < $rechargement->montant_centimes || $total < $rechargement->montant_centimes) {
            return $autorise === 0 ? null : $anomalie('montant payé inférieur au montant demandé');
        }

        $commandeId = $commande['id'] ?? null;
        if (! is_int($commandeId) || $commandeId <= 0) {
            return $anomalie('commande sans numéro');
        }

        return $commandeId;
    }

    /** Notre référence dans les « metadata » (HelloAsso les renvoie en objet ou en texte JSON). */
    private function referenceDansMetadata(mixed $metadata): ?string
    {
        if (is_string($metadata)) {
            $metadata = json_decode($metadata, true);
        }
        $reference = is_array($metadata) ? ($metadata['mytbk'] ?? null) : null;

        return is_string($reference) ? $reference : null;
    }
}
