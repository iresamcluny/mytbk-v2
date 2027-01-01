<?php

namespace App\Domaines\Harpags;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Exceptions\OperationRefusee;
use App\Domaines\Argent\Montant;
use App\Domaines\Argent\Solde;
use App\Domaines\Contestations\Contestations;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Permission;
use App\Domaines\Droits\Role;
use App\Domaines\Historique\Historique;
use App\Domaines\Pians\Pians;
use App\Domaines\Reglages\Reglages;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Les listes de buquage soumises par les bars (§ 4.1, « les deux circuits ») :
 *
 * 1. un bar prépare une liste (description, montant par unité, PG et
 *    quantités) : droit « Soumettre une liste de buquage » dans un rôle du bar ;
 * 2. un harpag's de l'entité du bar la valide (droit « Valider les listes
 *    harpag's ») : il peut d'abord corriger les quantités ou retirer des PG ;
 * 3. la validation est tout ou rien : s'il reste un PG que le journal
 *    refuserait, rien n'est buqué. Elle crée un lot (LotBuquage), annulable
 *    d'un bloc, avec le bar comme bénéficiaire et le harpag's comme opérateur.
 *
 * Le débit passe par BuquagesDeService (donc par Journal). Une liste ne peut
 * être décidée qu'une fois : la décision verrouille la ligne de la liste.
 */
class ListesDeBuquage
{
    private const LONGUEUR_DESCRIPTION = 100;

    private const QUANTITE_MAX = 99;

    private const LIGNES_MAX = 500;

    public function __construct(private BuquagesDeService $buquages) {}

    // --- Droits ----------------------------------------------------------------------

    public function peutSoumettre(Pg $pg, Pians $bar): bool
    {
        return MembreRole::with('role', 'niveau')->where('pg_id', $pg->id)->get()
            ->contains(fn (MembreRole $m) => ($m->role->pians_id === $bar->id
                    || ($m->role->pians_id === null
                        && ($m->role->entite === null || $m->role->entite === $bar->entite)
                        && in_array(Permission::TousLesBars->value, $m->niveau->permissions, true)))
                && in_array(Permission::SoumettreListeBuquage->value, $m->niveau->permissions, true));
    }

    /** Le rôle de série par lequel ce PG peut valider les listes de cette entité, s'il en a un. */
    public function roleDeValidation(Pg $pg, Entite $entite): ?Role
    {
        return MembreRole::with('role', 'niveau')->where('pg_id', $pg->id)->get()
            ->first(fn (MembreRole $m) => $m->role->entite === $entite
                && in_array(Permission::ValiderListesHarpags->value, $m->niveau->permissions, true))
            ?->role;
    }

    // --- Le bar soumet -----------------------------------------------------------------

    /**
     * @param  array<int, int>  $quantites  PG => quantité
     *
     * @throws OperationRefusee
     */
    public function soumettre(Pg $auteur, Pians $bar, string $description, int $montantUnitaire, array $quantites): ListeBuquage
    {
        if (! $this->peutSoumettre($auteur, $bar)) {
            throw new BuquageServiceRefuse('Tu n’as pas le droit de soumettre une liste pour ce bar.');
        }
        if (! $bar->actif) {
            throw new BuquageServiceRefuse('Ce bar n’est plus actif.');
        }

        $description = trim($description);
        $maximum = (int) Reglages::valeur('harpags.montant_max_centimes');

        if ($description === '') {
            throw new BuquageServiceRefuse('La description est obligatoire.');
        }
        if (mb_strlen($description) > self::LONGUEUR_DESCRIPTION) {
            throw new BuquageServiceRefuse('La description est trop longue ('.self::LONGUEUR_DESCRIPTION.' caractères au plus).');
        }
        if ($montantUnitaire <= 0 || $montantUnitaire > $maximum) {
            throw new BuquageServiceRefuse('Le montant par unité doit être entre 0,01 € et '.Montant::formater($maximum).'.');
        }

        $quantites = array_filter($quantites, fn ($q) => $q > 0);
        if ($quantites === []) {
            throw new BuquageServiceRefuse('Ajoute au moins un PG à la liste.');
        }
        if (count($quantites) > self::LIGNES_MAX) {
            throw new BuquageServiceRefuse('Une liste ne dépasse pas '.self::LIGNES_MAX.' PG : fais-en plusieurs.');
        }
        foreach ($quantites as $pgId => $quantite) {
            if ($quantite > self::QUANTITE_MAX) {
                throw new BuquageServiceRefuse('La quantité ne dépasse pas '.self::QUANTITE_MAX.' par PG.');
            }
        }

        $pgs = Pg::whereIn('id', array_keys($quantites))->whereNull('anonymise_le')->pluck('id');
        if ($pgs->count() !== count($quantites)) {
            throw new BuquageServiceRefuse('Un des PG de la liste n’existe plus.');
        }

        if ($deja = $this->memeListeEnAttente($bar, $description, $montantUnitaire, $quantites)) {
            throw new BuquageServiceRefuse("Cette liste est déjà envoyée (n° {$deja->id}, en attente). Change la description si c’en est une autre.");
        }

        return DB::transaction(function () use ($auteur, $bar, $description, $montantUnitaire, $quantites) {
            $liste = ListeBuquage::create([
                'pians_id' => $bar->id,
                'entite' => $bar->entite,
                'auteur_pg_id' => $auteur->id,
                'description' => $description,
                'montant_unitaire_centimes' => $montantUnitaire,
                'statut' => StatutListe::EnAttente,
            ]);
            foreach ($quantites as $pgId => $quantite) {
                $liste->lignes()->create(['pg_id' => $pgId, 'quantite' => $quantite]);
            }
            Historique::noter('harpags.liste_soumise', $liste, ['bar' => $bar->nom, 'lignes' => count($quantites)], $auteur->id);

            return $liste;
        });
    }

    /**
     * La même liste, déjà en attente : la réponse s'est perdue (mauvais réseau) et le bar a rappuyé
     * sur « Envoyer ». Validées toutes les deux, elles débiteraient chaque PG deux fois.
     *
     * @param  array<int, int>  $quantites
     */
    private function memeListeEnAttente(Pians $bar, string $description, int $montantUnitaire, array $quantites): ?ListeBuquage
    {
        ksort($quantites);

        return ListeBuquage::with('lignes')->where('pians_id', $bar->id)
            ->where('statut', StatutListe::EnAttente->value)
            ->where('description', $description)
            ->where('montant_unitaire_centimes', $montantUnitaire)
            ->get()
            ->first(fn (ListeBuquage $l) => $l->lignes->pluck('quantite', 'pg_id')->sortKeys()->all() == $quantites);
    }

    /** Le bar retire sa liste tant que les harpag's ne l'ont pas décidée. */
    public function retirer(Pg $auteur, ListeBuquage $liste): void
    {
        if (! $this->peutSoumettre($auteur, $liste->bar)) {
            throw new BuquageServiceRefuse('Tu n’as pas le droit de retirer cette liste.');
        }

        $this->decider($liste, function (ListeBuquage $l) use ($auteur) {
            $l->update(['statut' => StatutListe::Retiree, 'traite_par_pg_id' => $auteur->id, 'traite_le' => now()]);
            Historique::noter('harpags.liste_retiree', $l, [], $auteur->id);
        });
    }

    // --- Les harpag's décident ------------------------------------------------------------

    /** Change la quantité d'un PG d'une liste en attente (0 = le retirer). */
    public function changerQuantite(Pg $harpags, ListeBuquage $liste, int $pgId, int $quantite): void
    {
        $this->exigerValidation($harpags, $liste);
        if ($quantite < 0 || $quantite > self::QUANTITE_MAX) {
            throw new BuquageServiceRefuse('La quantité va de 0 à '.self::QUANTITE_MAX.'.');
        }

        DB::transaction(function () use ($harpags, $liste, $pgId, $quantite) {
            $liste = ListeBuquage::whereKey($liste->id)->lockForUpdate()->firstOrFail();
            $this->exigerEnAttente($liste);
            $ligne = $liste->lignes()->where('pg_id', $pgId)->first();
            if (! $ligne) {
                throw new BuquageServiceRefuse('Ce PG n’est pas dans la liste.');
            }

            if ($quantite === 0) {
                $ligne->delete();
            } else {
                $ligne->update(['quantite' => $quantite]);
            }
            Historique::noter('harpags.liste_modifiee', $liste, ['pg' => $pgId, 'quantite' => $quantite], $harpags->id);
        });
    }

    /**
     * Ce que donnerait la validation, ligne par ligne, sans rien enregistrer.
     *
     * @return list<array{ligne: LigneListeBuquage, pg: Pg, total: int, erreurs: list<string>, avertissements: list<string>}>
     */
    public function apercu(ListeBuquage $liste, ?string $motifComptesBloques = null): array
    {
        $resultat = [];
        $lignes = $liste->lignes()->with('pg')->get();
        // Tous les comptes en une fois : une liste va jusqu'à 500 PG.
        $comptes = Solde::de($liste->entite)->whereIn('pg_id', $lignes->pluck('pg_id'))->get()->keyBy('pg_id');

        foreach ($lignes as $ligne) {
            $total = $ligne->quantite * $liste->montant_unitaire_centimes;
            [$erreurs, $avertissements] = $this->buquages->controler($liste->entite, $ligne->pg, $total, $this->libelle($liste, $ligne), $motifComptesBloques, decouvertPermis: true, comptes: $comptes);
            $resultat[] = ['ligne' => $ligne, 'pg' => $ligne->pg, 'total' => $total, 'erreurs' => $erreurs, 'avertissements' => $avertissements];
        }

        return $resultat;
    }

    /**
     * Valide la liste : tout ou rien.
     *
     * @param  ?string  $motifComptesBloques  obligatoire s'il y a un compte bloqué ou désactivé (§ 3.8)
     *
     * @throws OperationRefusee
     */
    public function valider(Pg $harpags, ListeBuquage $liste, ?string $motifComptesBloques = null): LotBuquage
    {
        $role = $this->exigerValidation($harpags, $liste);

        $lot = DB::transaction(function () use ($harpags, $liste, $role, $motifComptesBloques) {
            $liste = ListeBuquage::whereKey($liste->id)->lockForUpdate()->firstOrFail();
            $this->exigerEnAttente($liste);

            $apercu = $this->apercu($liste, $motifComptesBloques);
            if ($apercu === []) {
                throw new BuquageServiceRefuse('La liste est vide : refuse-la plutôt.');
            }
            foreach ($apercu as $l) {
                if ($l['erreurs']) {
                    throw new BuquageServiceRefuse($l['pg']->nomAffiche().' : '.$l['erreurs'][0].' Rien n’a été buqué.');
                }
            }

            $total = array_sum(array_column($apercu, 'total'));
            $lot = LotBuquage::create([
                'role_id' => $role->id,
                'pians_id' => $liste->pians_id,
                'entite' => $liste->entite,
                'auteur_pg_id' => $harpags->id,
                'nom_fichier' => "Liste n° {$liste->id}",
                'empreinte_fichier' => hash('sha256', "liste-{$liste->id}"),
                'contenu_fichier' => '',
                'nombre_lignes' => count($apercu),
                'total_centimes' => $total,
            ]);

            // Si une ligne échoue malgré l'aperçu, la base de l'entité revient en arrière.
            DB::connection($liste->entite->connexion())->transaction(function () use ($apercu, $harpags, $role, $liste, $lot, $motifComptesBloques) {
                foreach ($apercu as $l) {
                    // Le motif ne concerne que les comptes bloqués ou désactivés : les autres ne le lisent pas sur leur compte.
                    $motif = $l['pg']->estActifSansZk($liste->entite) ? null : $motifComptesBloques;
                    $this->buquages->ecrire($harpags, $role, $liste->bar, $l['pg'], $l['total'], $this->libelle($liste, $l['ligne']), $motif, $this->uuidDeLigne($liste, $l['pg']), $lot->id, decouvertPermis: true);
                }
            });

            $liste->update(['statut' => StatutListe::Validee, 'traite_par_pg_id' => $harpags->id, 'traite_le' => now(), 'lot_id' => $lot->id]);
            Historique::noter('harpags.liste_validee', $liste, ['lot' => $lot->id, 'lignes' => count($apercu), 'total_centimes' => $total], $harpags->id);

            return $lot;
        });

        app(Contestations::class)->prevenirLesZidents($liste->bar, $lot->nombre_lignes, $lot->total_centimes, "liste n° {$liste->id}");

        return $lot;
    }

    public function refuser(Pg $harpags, ListeBuquage $liste, string $motif): void
    {
        $this->exigerValidation($harpags, $liste);
        $motif = trim($motif);
        if ($motif === '' || mb_strlen($motif) > 200) {
            throw new BuquageServiceRefuse('Un motif est obligatoire (200 caractères au plus) : le bar le verra.');
        }

        $this->decider($liste, function (ListeBuquage $l) use ($harpags, $motif) {
            $l->update(['statut' => StatutListe::Refusee, 'traite_par_pg_id' => $harpags->id, 'traite_le' => now(), 'motif_refus' => $motif]);
            Historique::noter('harpags.liste_refusee', $l, [], $harpags->id);
        });
    }

    /** Annule d'un bloc une liste déjà validée : les PG sont recrédités par contre-écritures. */
    public function annuler(Pg $harpags, ListeBuquage $liste): int
    {
        $this->exigerValidation($harpags, $liste);

        if ($liste->statut !== StatutListe::Validee || ! $liste->lot) {
            throw new BuquageServiceRefuse('Seule une liste validée s’annule.');
        }

        $nombre = $this->buquages->defaireLot($harpags, $liste->lot);
        $liste->refresh();
        Historique::noter('harpags.liste_annulee', $liste, ['lot' => $liste->lot_id], $harpags->id);

        return $nombre;
    }

    // --- Ce qui s'affiche -------------------------------------------------------------------

    /** @return Collection<int, ListeBuquage> */
    public function enAttente(Entite $entite): Collection
    {
        // Sans les lignes : l'écran les lit par apercu(), qui les relit de toute façon.
        return ListeBuquage::with('bar', 'auteur')->where('entite', $entite->value)
            ->where('statut', StatutListe::EnAttente->value)->orderBy('id')->get();
    }

    /** @return Collection<int, ListeBuquage> */
    public function deja(Entite $entite, int $nombre = 15): Collection
    {
        return ListeBuquage::with('bar', 'auteur', 'lignes')->where('entite', $entite->value)
            ->where('statut', '!=', StatutListe::EnAttente->value)->orderByDesc('id')->limit($nombre)->get();
    }

    /** @return Collection<int, ListeBuquage> */
    public function duBar(Pians $bar, int $nombre = 15): Collection
    {
        return ListeBuquage::with('lignes')->where('pians_id', $bar->id)->orderByDesc('id')->limit($nombre)->get();
    }

    // --- Garde-fous ----------------------------------------------------------------------------

    private function libelle(ListeBuquage $liste, LigneListeBuquage $ligne): string
    {
        return $liste->description.($ligne->quantite > 1 ? " (×{$ligne->quantite})" : '');
    }

    /** Le même PG dans la même liste a toujours le même identifiant : un double clic ne débite qu'une fois. */
    private function uuidDeLigne(ListeBuquage $liste, Pg $pg): string
    {
        $h = md5("liste-{$liste->id}-pg-{$pg->id}");

        // MariaDB vérifie la forme d'un UUID : version 4 et variante 10xx.
        return substr($h, 0, 8).'-'.substr($h, 8, 4).'-4'.substr($h, 13, 3).'-'.dechex((hexdec($h[16]) & 3) | 8).substr($h, 17, 3).'-'.substr($h, 20, 12);
    }

    private function exigerValidation(Pg $harpags, ListeBuquage $liste): Role
    {
        $role = $this->roleDeValidation($harpags, $liste->entite);
        if (! $role) {
            throw new BuquageServiceRefuse("Tu n'as pas le droit de valider les listes du compte {$liste->entite->libelle()}.");
        }

        return $role;
    }

    private function exigerEnAttente(ListeBuquage $liste): void
    {
        if ($liste->statut !== StatutListe::EnAttente) {
            throw new BuquageServiceRefuse("Cette liste a déjà été traitée ({$liste->statut->libelle()}).");
        }
    }

    /** Passe la liste de « en attente » à un autre état, une seule fois (la ligne est verrouillée). */
    private function decider(ListeBuquage $liste, callable $action): void
    {
        DB::transaction(function () use ($liste, $action) {
            $verrouillee = ListeBuquage::whereKey($liste->id)->lockForUpdate()->firstOrFail();
            $this->exigerEnAttente($verrouillee);
            $action($verrouillee);
        });
        $liste->refresh();
    }
}
