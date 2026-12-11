<?php

namespace App\Domaines\Harpags;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Montant;
use App\Domaines\Argent\Solde;
use Illuminate\Support\Collection;

/**
 * Les negat'ss : les PG dont le solde d'une entité est négatif (§ 4).
 * Recherche, filtre par prom's et tabagn's, tri, export CSV.
 * Lecture seule : rien ne bouge ici, la remise à zéro en masse est supprimée.
 */
class Negatss
{
    public const TRIS = ['solde' => 'Plus gros négatif', 'nom' => 'Nom', 'promo' => 'Prom’s'];

    /**
     * @return Collection<int, array{pg: Pg, solde: int}>
     */
    public function liste(Entite $entite, ?string $recherche = null, ?string $promo = null, ?string $tbk = null, string $tri = 'solde'): Collection
    {
        $soldes = Solde::de($entite)->where('solde_centimes', '<', 0)->pluck('solde_centimes', 'pg_id');

        $lignes = Pg::query()
            ->whereIn('id', $soldes->keys())
            ->recherche($recherche)
            ->when(trim((string) $promo) !== '', fn ($q) => $q->where('promo', trim($promo)))
            ->when(trim((string) $tbk) !== '', fn ($q) => $q->where('tbk', trim($tbk)))
            ->get()
            ->map(fn (Pg $pg) => ['pg' => $pg, 'solde' => (int) $soldes[$pg->id]]);

        $triees = match ($tri) {
            'nom' => $lignes->sortBy(fn ($l) => mb_strtolower($l['pg']->nomAffiche()), SORT_NATURAL),
            'promo' => $lignes->sortBy(fn ($l) => [$l['pg']->promo, mb_strtolower($l['pg']->nomAffiche())]),
            default => $lignes->sortBy('solde'),
        };

        return $triees->values();
    }

    /** Les prom's et tabagn's qui ont au moins un negat'ss, pour les filtres. */
    public function filtres(Entite $entite): array
    {
        $ids = Solde::de($entite)->where('solde_centimes', '<', 0)->pluck('pg_id');
        $pgs = Pg::query()->whereIn('id', $ids)->get(['promo', 'tbk']);

        return [
            'promos' => $pgs->pluck('promo')->filter()->unique()->sort()->values()->all(),
            'tbks' => $pgs->pluck('tbk')->filter()->unique()->sort()->values()->all(),
        ];
    }

    /** @param  Collection<int, array{pg: Pg, solde: int}>  $lignes */
    public function total(Collection $lignes): int
    {
        return (int) $lignes->sum('solde');
    }

    /**
     * Export CSV pour Excel : UTF-8 avec BOM, séparateur « ; », virgule décimale.
     *
     * @param  Collection<int, array{pg: Pg, solde: int}>  $lignes
     */
    public function exporterCsv(Collection $lignes): string
    {
        $sortie = "\u{FEFF}".implode(';', ['Buque', "Fam's", 'Prom\'s', "Tabagn's", 'Etat', 'Solde (€)'])."\r\n";

        foreach ($lignes as $l) {
            /** @var Pg $pg */
            $pg = $l['pg'];
            $sortie .= implode(';', [
                $this->cellule($pg->anonymise_le ? 'Compte anonymisé n° '.$pg->id : (string) $pg->buque),
                $this->cellule((string) $pg->fams),
                $this->cellule((string) $pg->promo),
                $this->cellule((string) $pg->tbk),
                $this->cellule($pg->etat->libelle()),
                str_replace(['−', ' €', ' '], ['-', '', ''], Montant::formater($l['solde'])),
            ])."\r\n";
        }

        return $sortie;
    }

    /** Protège une cellule : guillemets, et pas de formule si le texte commence par = + - @. */
    private function cellule(string $texte): string
    {
        if ($texte !== '' && str_contains('=+-@', $texte[0])) {
            $texte = "'".$texte;
        }

        return '"'.str_replace('"', '""', $texte).'"';
    }
}
