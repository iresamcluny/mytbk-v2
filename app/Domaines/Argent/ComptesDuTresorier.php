<?php

namespace App\Domaines\Argent;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\GestionComptes;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Exceptions\OperationRefusee;
use App\Domaines\Droits\Permission;
use App\Domaines\Harpags\EcritureCsv;
use Illuminate\Support\Collection;

/**
 * Les comptes d'une entité vus par son trésorier : tous les soldes (négat's,
 * posit's, pas à zéro ou tous, par état du compte), leur export, et le zk / dzk de plusieurs PG à la fois.
 *
 * Un zk ne bloque que le compte de cette entité, jamais l'autre.
 */
class ComptesDuTresorier
{
    public const FILTRES = ['tous' => 'Tous les PG', 'negatifs' => 'En négat’s', 'positifs' => 'En posit’s', 'non_soldes' => 'Pas à zéro'];

    public const TRIS = ['fams' => 'Fam’s', 'solde' => 'Solde'];

    public const MOTIF_MAX = 100;

    public function __construct(private GestionComptes $comptes) {}

    public function peut(Pg $auteur, Entite $entite): bool
    {
        return $auteur->aLaPermission(Permission::Tresorerie, entite: $entite);
    }

    /** @return Collection<int, array{pg: Pg, solde: int}> */
    public function liste(Entite $entite, ?string $recherche = null, ?string $promo = null, ?string $tbk = null, string $filtre = 'tous', string $tri = 'fams', ?EtatCompte $etat = null): Collection
    {
        $soldes = Solde::de($entite)
            ->when($filtre === 'negatifs', fn ($q) => $q->where('solde_centimes', '<', 0))
            // Comme dans l'ancien Buqueur : un solde à zéro compte comme « posit's ».
            ->when($filtre === 'positifs', fn ($q) => $q->where('solde_centimes', '>=', 0))
            ->when($filtre === 'non_soldes', fn ($q) => $q->where('solde_centimes', '!=', 0))
            ->pluck('solde_centimes', 'pg_id');

        $lignes = Pg::query()
            ->whereIn('id', $soldes->keys())
            ->recherche($recherche)
            ->when($etat, fn ($q) => $q->where('etat', $etat->value))
            ->when(trim((string) $promo) !== '', fn ($q) => $q->where('promo', trim($promo)))
            ->when(trim((string) $tbk) !== '', fn ($q) => $q->where('tbk', trim($tbk)))
            ->get()
            ->map(fn (Pg $pg) => ['pg' => $pg, 'solde' => (int) $soldes[$pg->id]]);

        return ($tri === 'solde'
            ? $lignes->sortBy('solde')
            : $lignes->sortBy(fn ($l) => $l['pg']->fams.' '.$l['pg']->nomAffiche(), SORT_NATURAL)
        )->values();
    }

    /** @return array{promos: list<string>, tbks: list<string>} */
    public function filtres(Entite $entite): array
    {
        // Les couples différents seulement : pas des milliers de PG pour remplir deux listes déroulantes.
        $couples = Pg::query()->whereIn('id', Solde::de($entite)->pluck('pg_id'))->distinct()->toBase()->get(['promo', 'tbk']);

        return [
            'promos' => $couples->pluck('promo')->filter()->unique()->sort()->values()->all(),
            'tbks' => $couples->pluck('tbk')->filter()->unique()->sort()->values()->all(),
        ];
    }

    /** @param  Collection<int, array{pg: Pg, solde: int}>  $lignes */
    public function csv(Collection $lignes, Entite $entite): string
    {
        $sortie = EcritureCsv::entete(['Buque', "Fam's", "Prom's", "Tabagn's", 'Etat', 'Solde (€)']);

        foreach ($lignes as $l) {
            $pg = $l['pg'];
            $sortie .= EcritureCsv::ligne([
                $pg->anonymise_le ? 'Compte anonymisé n° '.$pg->id : (string) $pg->buque,
                (string) $pg->fams,
                (string) $pg->promo,
                (string) $pg->tbk,
                $pg->libelleEtat($entite),
                EcritureCsv::euros($l['solde']),
            ]);
        }

        return $sortie;
    }

    /**
     * Zk (ou dzk) les PG choisis. Ne touche qu'au compte de cette entité et
     * qu'aux PG actifs : un PG désactivé ou archivé reste comme il est.
     *
     * @param  list<int>  $pgIds
     * @return int le nombre de comptes changés
     *
     * @throws OperationRefusee
     */
    public function zker(Pg $auteur, Entite $entite, array $pgIds, bool $zk, string $motif): int
    {
        if (! $this->peut($auteur, $entite)) {
            throw new OperationRefusee('Seul le trésorier du compte '.$entite->libelle().' peut zk ou dzk ici.');
        }
        $motif = trim($motif);
        if ($motif === '' || mb_strlen($motif) > self::MOTIF_MAX) {
            throw new OperationRefusee('Un motif est obligatoire ('.self::MOTIF_MAX.' caractères au plus).');
        }
        if ($pgIds === []) {
            throw new OperationRefusee('Sélectionne au moins un PG.');
        }

        $avecCompte = Solde::de($entite)->whereIn('pg_id', $pgIds)->pluck('pg_id');

        $pgs = Pg::query()->whereIn('id', $avecCompte)->where('etat', EtatCompte::Actif->value)->where($entite->colonneZk(), ! $zk)->whereNull('anonymise_le')->get()
            // On ne se zk pas soi-même par mégarde en sélectionnant toute sa prom's.
            ->reject(fn (Pg $pg) => $zk && $pg->id === $auteur->id);

        foreach ($pgs as $pg) {
            $this->comptes->changerZk($pg, $entite, $zk, $motif, $auteur->id);
        }

        return $pgs->count();
    }
}
