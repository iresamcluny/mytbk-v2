<?php

namespace App\Domaines\Caisse;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Annuaire\RecherchePg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Exceptions\OperationRefusee;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\LigneBuquage;
use App\Domaines\Argent\Montant;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\Solde;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Droits\Permission;
use App\Domaines\Historique\Historique;
use App\Domaines\Pians\Pians;
use App\Domaines\Reglages\Reglages;
use App\Domaines\Sondages\Sondages;
use App\Domaines\Stock\Stock;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/**
 * Le mode hors ligne de la caisse, et le secours papier.
 *
 * Pendant une coupure, la caisse déjà ouverte vérifie elle-même les ventes avec
 * une copie des comptes (annuaire), les garde sur le PC, puis les envoie au
 * retour du réseau (enregistrer). La feuille papier importée le lendemain passe
 * par le même chemin.
 *
 * La boisson est déjà servie : on n'applique donc pas après coup les refus de
 * comptoir (ZK, désactivé, sondage, sans alcool), que la caisse a appliqués sur
 * sa copie. Les règles d'argent du journal, elles, restent (découvert, mode
 * absence). Ce qui ne passe pas n'est jamais perdu : la vente reste « refusée »
 * jusqu'à ce que le zident ou le trésorier la traite.
 */
class HorsLigne
{
    /** Au-delà, une vente envoyée par une caisse attend qu'on la vérifie. */
    private const AGE_MAX_JOURS = 7;

    public function __construct(private Journal $journal, private Stock $stock, private Sondages $sondages) {}

    public static function actif(): bool
    {
        return (int) Reglages::valeur('caisse.hors_ligne_actif') === 1;
    }

    /** Qui peut traiter les ventes refusées et importer la feuille papier. */
    public function peutTraiter(Pg $pg, Pians $bar): bool
    {
        return $pg->aLaPermission(Permission::AnnulerHorsDelai, $bar)
            || $pg->aLaPermission(Permission::Tresorerie, entite: $bar->entite);
    }

    // --- Ce que la caisse garde pour travailler sans réseau -------------------

    /**
     * La copie des comptes de l'entité du bar : juste de quoi trouver un client
     * et savoir si on peut le servir. Ni e-mail, ni téléphone, ni raison d'un
     * « sans alcool ».
     *
     * @return list<array{i: int, n: string, q: string, f: string, s: int, a: bool, r: ?string}>
     */
    public function annuaire(Pians $bar): array
    {
        $soldes = Solde::de($bar->entite)->get()->keyBy('pg_id');

        $pgs = Pg::query()
            ->whereKey($soldes->keys())
            ->whereNull('anonymise_le')
            ->whereIn('etat', [EtatCompte::Actif, EtatCompte::Bloque, EtatCompte::Desactive])
            ->get();

        $sondage = $this->sondages->pgBloques($pgs);

        return $pgs->map(function (Pg $pg) use ($soldes, $sondage) {
            $solde = $soldes[$pg->id];

            return [
                'i' => $pg->id,
                'n' => $pg->nomAffiche(),
                'q' => (string) $pg->buque,
                'f' => trim($pg->fams.' '.$pg->promsAvecTbk()),
                // Pour ranger comme en ligne : tabagn's montré en premier (0), puis prom's.
                't' => RecherchePg::rangTbk($pg),
                'p' => (int) $pg->promo,
                's' => (int) $solde->solde_centimes,
                'a' => (bool) $pg->avec_alcool,
                'r' => match (true) {
                    $pg->etat === EtatCompte::Bloque => 'Compte ZK : voir le trésorier.',
                    $pg->etat !== EtatCompte::Actif => 'Compte désactivé : voir le trésorier.',
                    $solde->absence_depuis !== null => 'Compte en pause (mode absence) : pas de buquage.',
                    isset($sondage[$pg->id]) => 'Sondage à voter avant de consommer.',
                    default => null,
                },
            ];
        })->values()->all();
    }

    /** Preuve que ce serveur était là : gardée avec chaque vente hors ligne, au lieu de son PIN. */
    public function jetonServeur(Pg $serveur, Pians $bar): string
    {
        return Crypt::encryptString(json_encode(['pg' => $serveur->id, 'bar' => $bar->id, 'le' => now()->getTimestamp()]));
    }

    /** Le serveur d'un jeton, s'il est authentique, récent, et toujours serveur de ce bar. */
    public function serveurDuJeton(?string $jeton, Pians $bar): ?Pg
    {
        if (! $jeton) {
            return null;
        }

        try {
            $lu = json_decode(Crypt::decryptString($jeton), true);
        } catch (DecryptException) {
            return null;
        }

        if (($lu['bar'] ?? null) !== $bar->id || ($lu['le'] ?? 0) < now()->subDays(self::AGE_MAX_JOURS)->getTimestamp()) {
            return null;
        }

        $pg = Pg::find($lu['pg']);

        return $pg && $pg->etat === EtatCompte::Actif && $pg->aLaPermission(Permission::Buquer, $bar) ? $pg : null;
    }

    // --- Enregistrer une vente faite sans le serveur --------------------------

    /**
     * Rejouer le même uuid ne change rien.
     *
     * @param  list<array{id: int, qte: int, prix?: ?int}>  $panier  « prix » : le prix unitaire annoncé au client
     * @return array{statut: string, motif: ?string}
     */
    public function enregistrer(
        string $uuid,
        Pians $bar,
        ?Caisse $caisse,
        int $pgId,
        array $panier,
        ?CarbonInterface $effectueLe,
        ?Pg $serveur,
        string $origine = VenteHorsLigne::CAISSE,
    ): array {
        if (! Str::isUuid($uuid)) {
            return ['statut' => 'erreur', 'motif' => 'Identifiant illisible.'];
        }

        if ($deja = VenteHorsLigne::where('uuid', $uuid)->first()) {
            return ['statut' => $deja->statut, 'motif' => $deja->motif_refus];
        }

        // La demande de la caisse était arrivée avant la coupure, seule la réponse s'était perdue.
        if (Mouvement::de($bar->entite)->where('uuid', $uuid)->exists()) {
            return ['statut' => VenteHorsLigne::ENREGISTREE, 'motif' => null];
        }

        $maintenant = now();
        $heure = $effectueLe && $effectueLe->lt($maintenant) ? CarbonImmutable::instance($effectueLe)->utc() : CarbonImmutable::instance($maintenant);
        [$lignes, $total, $probleme] = $this->lignes($bar, $panier);

        if ($probleme === null && $origine === VenteHorsLigne::CAISSE && $heure->lt($maintenant->copy()->subDays(self::AGE_MAX_JOURS))) {
            $probleme = 'Vente de plus de '.self::AGE_MAX_JOURS.' jours : à vérifier.';
        }

        $vente = new VenteHorsLigne([
            'uuid' => $uuid,
            'origine' => $origine,
            'entite' => $bar->entite,
            'pians_id' => $bar->id,
            'caisse_id' => $caisse?->id,
            'pg_id' => Pg::whereKey($pgId)->exists() ? $pgId : null,
            'serveur_pg_id' => $serveur?->id,
            'effectue_le' => $heure,
            'lignes' => $lignes,
            'total_centimes' => $total,
            'recue_le' => $maintenant,
        ]);

        $this->buquer($vente, $bar, $probleme);
        $vente->save();

        return ['statut' => $vente->statut, 'motif' => $vente->motif_refus];
    }

    /**
     * Nouvel essai d'une vente refusée (compte rechargé, ou nouveau prix
     * accepté) : elle est buquée aux prix d'aujourd'hui.
     *
     * @throws BuquageRefuse
     */
    public function reessayer(VenteHorsLigne $vente, Pg $auteur): void
    {
        $bar = $this->verifierTraitement($vente, $auteur);

        [$lignes, $total, $probleme] = $this->lignes($bar, array_map(fn (array $l) => ['id' => $l['produit_id'], 'qte' => $l['quantite']], $vente->lignes));
        if ($probleme === null) {
            $vente->lignes = $lignes;
            $vente->total_centimes = $total;
        }

        $this->buquer($vente, $bar, $probleme);

        if ($vente->statut !== VenteHorsLigne::ENREGISTREE) {
            $vente->save();
            throw new BuquageRefuse($vente->motif_refus);
        }

        $vente->fill(['traitee_par_pg_id' => $auteur->id, 'traitee_le' => now()])->save();
        Historique::noter('hors_ligne.buquee', Pg::find($vente->pg_id), ['montant_centimes' => -$vente->total_centimes], $auteur->id);
    }

    /**
     * La vente ne sera pas buquée (réglée autrement, erreur, offerte) : on dit pourquoi.
     *
     * @throws BuquageRefuse
     */
    public function classer(VenteHorsLigne $vente, Pg $auteur, string $note): void
    {
        $this->verifierTraitement($vente, $auteur);

        $note = trim($note);
        if ($note === '') {
            throw new BuquageRefuse('Indique pourquoi cette vente n’est pas buquée.');
        }

        $vente->fill(['statut' => VenteHorsLigne::CLASSEE, 'note' => mb_substr($note, 0, 200), 'traitee_par_pg_id' => $auteur->id, 'traitee_le' => now()])->save();
        // Pas de note dans l'historique : texte libre, qui ne s'efface pas à l'anonymisation.
        Historique::noter('hors_ligne.classee', Pg::find($vente->pg_id), ['montant_centimes' => -$vente->total_centimes], $auteur->id);
    }

    private function verifierTraitement(VenteHorsLigne $vente, Pg $auteur): Pians
    {
        $bar = Pians::findOrFail($vente->pians_id);

        if (! $this->peutTraiter($auteur, $bar)) {
            throw new BuquageRefuse('Seul un zident du bar ou le trésorier peut traiter cette vente.');
        }

        if ($vente->fresh()->statut !== VenteHorsLigne::REFUSEE) {
            throw new BuquageRefuse('Cette vente a déjà été traitée.');
        }

        return $bar;
    }

    /** Passe la vente au journal, et note sur elle ce qui s'est passé. */
    private function buquer(VenteHorsLigne $vente, Pians $bar, ?string $probleme): void
    {
        $vente->statut = VenteHorsLigne::REFUSEE;

        if ($probleme === null && $vente->pg_id === null) {
            $probleme = 'Compte introuvable.';
        }

        if ($probleme !== null) {
            $vente->motif_refus = $probleme;

            return;
        }

        try {
            $mouvement = $this->journal->enregistrer(new NouvelleEcriture(
                entite: $bar->entite,
                pgId: $vente->pg_id,
                type: TypeMouvement::Conso,
                montantCentimes: -$vente->total_centimes,
                canal: Canal::Caisse,
                operateurPgId: $vente->serveur_pg_id,
                piansId: $bar->id,
                caisseId: $vente->caisse_id,
                uuid: $vente->uuid,
                effectueLe: $vente->effectue_le,
                lignes: array_map(fn (array $l) => $this->ligneBuquage($l), $vente->lignes),
            ));
        } catch (OperationRefusee $e) {
            $vente->motif_refus = mb_substr($e->getMessage(), 0, 500);

            return;
        }

        $this->stock->decompterVente($mouvement);

        $vente->statut = VenteHorsLigne::ENREGISTREE;
        $vente->motif_refus = null;
        $vente->mouvement_id = $mouvement->id;
    }

    /**
     * Les lignes aux prix du bar. Une conso masquée depuis reste comptée : elle a
     * été servie. Un prix annoncé différent du prix actuel demande un humain.
     *
     * @return array{0: list<array<string, mixed>>, 1: int, 2: ?string}
     */
    private function lignes(Pians $bar, array $panier): array
    {
        $quantites = [];
        $annonces = [];
        foreach ($panier as $ligne) {
            $id = (int) ($ligne['id'] ?? 0);
            $qte = (int) ($ligne['qte'] ?? 0);
            if ($id > 0 && $qte > 0 && $qte <= 999) {
                $quantites[$id] = ($quantites[$id] ?? 0) + $qte;
                if (isset($ligne['prix'])) {
                    $annonces[$id] = (int) $ligne['prix'];
                }
            }
        }

        $produits = Produit::query()->whereKey(array_keys($quantites))->where('pians_id', $bar->id)->get()->keyBy('id');

        $lignes = [];
        $total = 0;
        $probleme = $quantites === [] ? 'Panier vide.' : null;
        foreach ($quantites as $id => $quantite) {
            $produit = $produits->get($id);
            $prix = $produit?->prix_centimes ?? ($annonces[$id] ?? 0);
            $nom = $produit?->nom ?? 'Conso inconnue';
            $lignes[] = ['produit_id' => $id, 'libelle' => $nom, 'quantite' => $quantite, 'prix_centimes' => $annonces[$id] ?? $prix];
            $total += $quantite * ($annonces[$id] ?? $prix);

            if (! $produit) {
                $probleme = 'Une conso n’existe plus dans ce bar.';
            } elseif (isset($annonces[$id]) && $annonces[$id] !== $prix) {
                $probleme = "Le prix de « $nom » a changé : ".Montant::formater($annonces[$id]).' annoncé, '.Montant::formater($prix).' aujourd’hui.';
            }
        }

        if ($probleme === null && $total === 0) {
            $probleme = 'Un buquage de 0 € ne s’enregistre pas.';
        }
        $maximum = (int) Reglages::valeur('caisse.montant_max_centimes');
        if ($probleme === null && $total > $maximum) {
            $probleme = 'Montant trop élevé pour un seul buquage (maximum '.Montant::formater($maximum).').';
        }

        return [$lignes, $total, $probleme];
    }

    private function ligneBuquage(array $ligne): LigneBuquage
    {
        $produit = Produit::find($ligne['produit_id']);

        return new LigneBuquage(
            produitId: $ligne['produit_id'],
            libelle: $ligne['libelle'],
            quantite: $ligne['quantite'],
            prixUnitaireCentimes: $ligne['prix_centimes'],
            degreDixiemes: $produit->degre_dixiemes ?? 0,
            volumeCl: $produit?->volume_cl,
        );
    }
}
