<?php

namespace App\Domaines\Argent;

use App\Domaines\Annuaire\BlocageNegatss;
use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Exceptions\OperationRefusee;
use App\Domaines\Contestations\Contestations;
use App\Domaines\Droits\Permission;
use App\Domaines\Historique\Historique;
use App\Domaines\Notifications\Avis;
use App\Domaines\Notifications\TypeNotification;
use App\Domaines\Reglages\Modules;
use App\Domaines\Reglages\Reglages;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Envoyer de l'argent à un autre PG (§ 3.9), depuis MyTBK :
 *
 * - dans la même entité seulement (Asso vers Asso, MP vers MP) ;
 * - jamais de négatif, pas de plafond : la seule limite est le solde ;
 * - confirmé par le mot de passe du PG (trop d'essais faux = bloqué un moment) ;
 * - un expéditeur ZK, désactivé ou en mode absence ne peut pas envoyer ;
 *   un destinataire désactivé ou archivé ne peut pas recevoir (un ZK, si :
 *   ça peut l'aider à sortir du négatif) ;
 * - pas d'annulation par l'expéditeur : seul le trésorier de l'entité annule,
 *   par contre-écriture, si le destinataire est d'accord ;
 * - un envoi du même montant qu'une recharge toute récente est signalé
 *   « à vérifier » au trésorier (§ 3.10, sécurité renforcée).
 *
 * L'argent bouge dans Journal::envoyer (débit + crédit, ensemble ou rien).
 * Écrans : Livewire\Argent\EnvoyerAUnPg (PG) et Livewire\Argent\EnvoisDuCompte
 * (trésorier, mode service). Module activable : réglage `modules.envois`.
 */
class EnvoisEntrePg
{
    /** Longueur maximale du motif écrit par l'expéditeur. */
    public const MOTIF_MAX = 100;

    /** Longueur maximale du motif d'annulation du trésorier. */
    public const MOTIF_ANNULATION_MAX = 150;

    /** Les mouvements qui apportent de l'argent sur un compte (pour l'alerte « à vérifier »). */
    private const RECHARGES = [TypeMouvement::RechargeCb, TypeMouvement::ApproEspeces, TypeMouvement::ApproCheque, TypeMouvement::ApproVirement];

    public function __construct(private Journal $journal, private BlocageNegatss $blocage) {}

    public function ouvert(): bool
    {
        return Modules::actif(Modules::ENVOIS);
    }

    /**
     * Les comptes depuis lesquels ce PG peut envoyer (ceux qu'il a).
     *
     * @return list<Entite>
     */
    public function comptesDe(Pg $pg): array
    {
        return array_values(array_filter(Entite::cases(), fn (Entite $e) => $this->journal->aUnCompte($e, $pg->id)));
    }

    /**
     * Les PG qu'on peut choisir comme destinataire : la recherche commune
     * (RecherchePg), sans soi-même, sans les comptes fermés, et seulement
     * ceux qui ont un compte dans l'entité.
     *
     * @return Collection<int, Pg>
     */
    public function rechercherDestinataires(Pg $expediteur, Entite $entite, string $recherche, int $nombre = 5): Collection
    {
        $pgs = $this->destinatairesPossibles()->where('id', '!=', $expediteur->id)
            ->recherche($recherche, false)->orderBy('buque')->limit($nombre * 4)->get();
        // Les soldes du compte 2 sont dans une autre base : pas de jointure possible.
        $avecCompte = Solde::de($entite)->whereIn('pg_id', $pgs->pluck('id'))->pluck('pg_id')->all();

        return $pgs->filter(fn (Pg $pg) => in_array($pg->id, $avecCompte, false))->take($nombre)->values();
    }

    /**
     * Toutes les vérifications avant l'argent : module, expéditeur, destinataire,
     * montant. Le solde et le mode absence sont revérifiés par le journal, sous verrou.
     *
     * @throws OperationRefusee
     */
    public function verifier(Pg $expediteur, ?Pg $destinataire, Entite $entite, ?int $centimes): void
    {
        if (! $this->ouvert()) {
            throw new OperationRefusee('Les envois entre PG sont fermés pour l’instant.');
        }
        if ($expediteur->anonymise_le !== null || $expediteur->etat !== EtatCompte::Actif) {
            throw new OperationRefusee('Ton compte ne peut pas envoyer d’argent.');
        }
        if ($expediteur->estZk($entite)) {
            throw new OperationRefusee("Ton compte {$entite->libelle()} est ZK (bloqué) : tu ne peux pas envoyer d’argent depuis ce compte.");
        }
        if (! $this->journal->aUnCompte($entite, $expediteur->id)) {
            throw new OperationRefusee("Tu n'as pas de compte {$entite->libelle()}.");
        }
        if (! $destinataire) {
            throw new OperationRefusee('Choisis d’abord à qui tu envoies.');
        }
        if ($destinataire->id === $expediteur->id) {
            throw new OperationRefusee('On ne s’envoie pas d’argent à soi-même.');
        }
        if ($destinataire->anonymise_le !== null || $destinataire->etat !== EtatCompte::Actif) {
            throw new OperationRefusee('Ce compte est fermé ('.mb_strtolower($destinataire->etat->libelle()).') : il ne peut pas recevoir d’argent.');
        }
        if (! $this->journal->aUnCompte($entite, $destinataire->id)) {
            throw new OperationRefusee("Ce PG n'a pas de compte {$entite->libelle()}.");
        }
        if ($centimes === null || $centimes <= 0) {
            throw new OperationRefusee('Indique un montant (exemple : 5,00).');
        }
        $solde = (int) $this->journal->solde($entite, $expediteur->id);
        if ($centimes > $solde) {
            throw new OperationRefusee('Tu as '.Montant::formater($solde).' sur ton compte '.$entite->libelle().' : un envoi ne peut jamais te mettre en négatif.');
        }
    }

    /**
     * Envoie l'argent, après la confirmation par mot de passe.
     *
     * @throws OperationRefusee
     */
    public function envoyer(Pg $expediteur, Pg $destinataire, Entite $entite, int $centimes, string $motDePasse, ?string $motif, string $uuid): EnvoiEntrePg
    {
        // Le même envoi redemandé (réponse perdue, mauvais réseau) : il est déjà
        // parti, on le redit au lieu de répondre « solde insuffisant ».
        $deja = EnvoiEntrePg::de($entite)->where('uuid', $uuid)->where('expediteur_pg_id', $expediteur->id)->first();
        if ($deja && $deja->destinataire_pg_id === $destinataire->id && $deja->montant_centimes === $centimes) {
            $this->verifierMotDePasse($expediteur, $motDePasse);

            return $deja;
        }

        $this->verifier($expediteur, $destinataire, $entite, $centimes);
        $this->verifierMotDePasse($expediteur, $motDePasse);

        $motif = $motif !== null && trim($motif) !== '' ? mb_substr(trim($motif), 0, self::MOTIF_MAX) : null;
        $aVerifier = $this->suitUneRecharge($entite, $expediteur, $centimes);

        $envoi = $this->journal->envoyer($entite, $expediteur->id, $destinataire->id, $centimes, $motif, $uuid, $aVerifier);
        if (! $envoi->wasRecentlyCreated) {
            // Double clic : le premier envoi est déjà noté.
            return $envoi;
        }

        Historique::noter('argent.envoi', $destinataire, [
            'entite' => $entite->libelle(),
            'envoi' => $envoi->id,
            'centimes' => $centimes,
            'a_verifier' => $aVerifier,
        ], $expediteur->id);
        if ($aVerifier) {
            Log::warning('Envoi entre PG à vérifier : même montant qu’une recharge récente.', ['entite' => $entite->libelle(), 'envoi' => $envoi->id]);
        }

        $destinataire->notify(new Avis(
            TypeNotification::Envoi,
            'Envoi reçu',
            $expediteur->nomAffiche().' t’a envoyé '.Montant::formater($centimes).' sur ton compte '.$entite->libelle().($motif ? ' : '.$motif : '').'.',
            route('accueil'),
        ));

        // Plus en négatif : un blocage automatique de 3 h tombe tout de suite.
        $this->blocage->leverPour($destinataire);

        return $envoi;
    }

    /**
     * Le mot de passe du PG, avec un nombre d'essais limité (réglages
     * argent.envoi_essais_mot_de_passe et argent.envoi_blocage_minutes).
     *
     * @throws OperationRefusee
     */
    public function verifierMotDePasse(Pg $pg, string $motDePasse): void
    {
        $cle = 'envoi-mot-de-passe:'.$pg->id;
        $essais = (int) Reglages::valeur('argent.envoi_essais_mot_de_passe');

        if (RateLimiter::tooManyAttempts($cle, $essais)) {
            $minutes = (int) ceil(RateLimiter::availableIn($cle) / 60);
            throw new OperationRefusee("Trop de mots de passe faux : réessaie dans {$minutes} min.");
        }

        if ($motDePasse === '' || ! Hash::check($motDePasse, (string) $pg->password)) {
            RateLimiter::hit($cle, (int) Reglages::valeur('argent.envoi_blocage_minutes') * 60);
            if (RateLimiter::tooManyAttempts($cle, $essais)) {
                Historique::noter('argent.envoi_bloque', $pg, ['essais' => $essais], $pg->id);
            }
            throw new OperationRefusee('Mot de passe incorrect.');
        }

        RateLimiter::clear($cle);
    }

    /** Recharge du même montant juste avant l'envoi (non annulée) ? */
    public function suitUneRecharge(Entite $entite, Pg $expediteur, int $centimes): bool
    {
        $minutes = (int) Reglages::valeur('argent.envoi_alerte_minutes');
        if ($minutes === 0) {
            return false;
        }

        return Mouvement::de($entite)
            ->where('pg_id', $expediteur->id)
            ->whereIn('type', array_map(fn (TypeMouvement $t) => $t->value, self::RECHARGES))
            ->where('montant_centimes', $centimes)
            ->where('enregistre_le', '>=', now()->subMinutes($minutes))
            ->whereNotExists(fn ($q) => $q->from('mouvements as a')->whereColumn('a.annule_mouvement_id', 'mouvements.id'))
            ->exists();
    }

    /**
     * L'expéditeur ou le destinataire signale un envoi (erreur, doute) : rien
     * ne bouge, les trésoriers du compte sont prévenus. Une fois par envoi.
     *
     * @throws OperationRefusee
     */
    public function signaler(Pg $auteur, EnvoiEntrePg $envoi, ?string $motif): void
    {
        if (! in_array($auteur->id, [$envoi->expediteur_pg_id, $envoi->destinataire_pg_id], true)) {
            throw new OperationRefusee('Cet envoi ne te concerne pas.');
        }
        if ($envoi->estAnnule()) {
            throw new OperationRefusee('Cet envoi a déjà été annulé.');
        }
        if ($envoi->signale_le !== null) {
            throw new OperationRefusee('Cet envoi a déjà été signalé au trésorier.');
        }
        $motif = trim((string) $motif);
        if ($motif === '') {
            throw new OperationRefusee('Explique le problème en quelques mots.');
        }

        $envoi->forceFill([
            'signale_le' => now(),
            'signale_par_pg_id' => $auteur->id,
            'motif_signalement' => mb_substr($motif, 0, self::MOTIF_ANNULATION_MAX),
        ])->save();

        // Ni nom ni motif dans l'historique : il ne s'efface pas à l'anonymisation.
        Historique::noter('argent.envoi_signale', $auteur, ['entite' => $envoi->entite->libelle(), 'envoi' => $envoi->id], $auteur->id);

        Notification::send(app(Contestations::class)->tresoriers($envoi->entite), new Avis(
            TypeNotification::Envoi,
            'Envoi signalé',
            $auteur->nomAffiche().' signale un envoi de '.Montant::formater($envoi->montant_centimes).' sur le compte '.$envoi->entite->libelle().'.',
            route('service.envois'),
        ));
    }

    /** Le trésorier a lu le signalement et ne touche pas à l'envoi. */
    public function classerLeSignalement(Pg $auteur, EnvoiEntrePg $envoi): void
    {
        if (! $this->peutAnnuler($auteur, $envoi->entite)) {
            throw new OperationRefusee('Seul le trésorier du compte '.$envoi->entite->libelle().' classe un signalement.');
        }
        if (! $envoi->signalementEnAttente()) {
            return;
        }

        $envoi->forceFill(['signalement_classe_le' => now()])->save();
        Historique::noter('argent.envoi_signalement_classe', null, ['entite' => $envoi->entite->libelle(), 'envoi' => $envoi->id], $auteur->id);
    }

    public function peutAnnuler(Pg $auteur, Entite $entite): bool
    {
        return $auteur->aLaPermission(Permission::Tresorerie, entite: $entite);
    }

    /**
     * Le trésorier de l'entité annule un envoi (erreur, destinataire d'accord) :
     * contre-écriture sur les deux comptes, motif obligatoire.
     *
     * @throws OperationRefusee
     */
    public function annuler(Pg $auteur, EnvoiEntrePg $envoi, ?string $motif): EnvoiEntrePg
    {
        if (! $this->peutAnnuler($auteur, $envoi->entite)) {
            throw new OperationRefusee('Seul le trésorier du compte '.$envoi->entite->libelle().' peut annuler un envoi.');
        }
        $motif = trim((string) $motif);
        if ($motif === '') {
            throw new OperationRefusee('Indique pourquoi tu annules cet envoi.');
        }
        $motif = mb_substr($motif, 0, self::MOTIF_ANNULATION_MAX);

        $annule = $this->journal->annulerEnvoi($envoi, $auteur->id, $motif);

        Historique::noter('argent.envoi_annule', Pg::find($envoi->expediteur_pg_id), [
            'entite' => $envoi->entite->libelle(),
            'envoi' => $envoi->id,
            'centimes' => $envoi->montant_centimes,
            'destinataire' => $envoi->destinataire_pg_id,
            'motif' => $motif,
        ], $auteur->id);

        // L'expéditeur retrouve son argent : s'il était bloqué pour negat'ss, ça tombe.
        if ($expediteur = Pg::find($envoi->expediteur_pg_id)) {
            $this->blocage->leverPour($expediteur);
        }

        return $annule;
    }

    /**
     * Les derniers envois d'un PG, envoyés et reçus, sur ses deux comptes,
     * du plus récent au plus ancien.
     *
     * @return Collection<int, array{envoi: EnvoiEntrePg, recu: bool, autre: ?Pg}>
     */
    public function derniersDe(Pg $pg, int $nombre = 10): Collection
    {
        $envois = collect();
        foreach (Entite::cases() as $entite) {
            $envois = $envois->concat(EnvoiEntrePg::de($entite)
                ->where(fn ($q) => $q->where('expediteur_pg_id', $pg->id)->orWhere('destinataire_pg_id', $pg->id))
                ->latest('id')->limit($nombre)->get());
        }
        $envois = $envois->sortByDesc(fn (EnvoiEntrePg $e) => $e->cree_le->getTimestamp())->take($nombre)->values();
        $pgs = Pg::whereIn('id', $envois->pluck('expediteur_pg_id')->merge($envois->pluck('destinataire_pg_id'))->unique())->get()->keyBy('id');

        return $envois->map(function (EnvoiEntrePg $e) use ($pg, $pgs) {
            $recu = $e->destinataire_pg_id === $pg->id;

            return ['envoi' => $e, 'recu' => $recu, 'autre' => $pgs[$recu ? $e->expediteur_pg_id : $e->destinataire_pg_id] ?? null];
        });
    }

    /**
     * Les derniers envois d'un compte, pour le trésorier (les « à vérifier » d'abord).
     *
     * @return Collection<int, array{envoi: EnvoiEntrePg, expediteur: ?Pg, destinataire: ?Pg}>
     */
    public function derniers(Entite $entite, int $nombre = 30): Collection
    {
        $envois = EnvoiEntrePg::de($entite)->orderByRaw('(a_verifier = 1 or (signale_le is not null and signalement_classe_le is null)) and annule_le is null desc')->latest('id')->limit($nombre)->get();
        $pgs = Pg::whereIn('id', $envois->pluck('expediteur_pg_id')->merge($envois->pluck('destinataire_pg_id'))->unique())->get()->keyBy('id');

        return $envois->map(fn (EnvoiEntrePg $e) => [
            'envoi' => $e,
            'expediteur' => $pgs[$e->expediteur_pg_id] ?? null,
            'destinataire' => $pgs[$e->destinataire_pg_id] ?? null,
        ]);
    }

    /**
     * Le libellé des mouvements d'envoi d'une liste, vu par le PG : « Envoi à
     * Pichet 93 Cl224 : pizza » ou « Reçu de … ». Clé : « <entité>-<id du mouvement> ».
     *
     * @param  Collection<int, Mouvement>  $mouvements
     * @return array<string, string>
     */
    public function libelles(Collection $mouvements): array
    {
        $libelles = [];
        foreach (Entite::cases() as $entite) {
            $ids = $mouvements->filter(fn (Mouvement $m) => $m->entite === $entite && $m->type === TypeMouvement::Envoi)->pluck('id');
            if ($ids->isEmpty()) {
                continue;
            }
            $envois = EnvoiEntrePg::de($entite)->whereIn('debit_mouvement_id', $ids)->orWhereIn('credit_mouvement_id', $ids)->get();
            $pgs = Pg::whereIn('id', $envois->pluck('expediteur_pg_id')->merge($envois->pluck('destinataire_pg_id'))->unique())->get()->keyBy('id');
            foreach ($envois as $e) {
                $motif = $e->motif ? ' : '.$e->motif : '';
                $libelles[$entite->value.'-'.$e->debit_mouvement_id] = 'Envoi à '.(($pgs[$e->destinataire_pg_id] ?? null)?->nomAffiche() ?? 'un PG').$motif;
                $libelles[$entite->value.'-'.$e->credit_mouvement_id] = 'Reçu de '.(($pgs[$e->expediteur_pg_id] ?? null)?->nomAffiche() ?? 'un PG').$motif;
            }
        }

        return $libelles;
    }

    /** Les PG encore capables de recevoir (ni désactivés, ni archivés, ni anonymisés). */
    private function destinatairesPossibles(): Builder
    {
        return Pg::query()->whereNull('anonymise_le')->where('etat', EtatCompte::Actif->value);
    }
}
