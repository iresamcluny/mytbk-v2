<?php

namespace App\Domaines\Argent;

use App\Domaines\Annuaire\Pg;
use Illuminate\Support\Collection;

/**
 * Tout ce qui a bougé sur les comptes d'un PG (buquages, recharges, envois,
 * annulations), Asso et MP mélangés, du plus récent au plus ancien.
 * Lecture seule : écran « Mes buquages ».
 */
class HistoriqueDuPg
{
    /** @return Collection<int, Mouvement> */
    public function mouvements(Pg $pg, int $limite): Collection
    {
        // Chaque compte a sa base : on lit les deux, puis on garde les plus récents.
        return collect(Entite::cases())
            ->flatMap(fn (Entite $entite) => Mouvement::de($entite)->where('pg_id', $pg->id)
                ->orderByDesc('effectue_le')->orderByDesc('id')->limit($limite)->get())
            ->sortByDesc(fn (Mouvement $m) => $m->effectue_le->getTimestamp() * 1000000 + $m->id)
            ->take($limite)->values();
    }

    /**
     * Les lignes reprises de l'ancien Buqueur, Asso et MP mélangés, du plus
     * récent au plus ancien.
     *
     * @return Collection<int, array{entite: Entite, ligne: AncienBuquage}>
     */
    public function anciens(int $pgId, int $limite, ?Entite $seule = null): Collection
    {
        return collect($seule ? [$seule] : Entite::cases())
            ->flatMap(fn (Entite $entite) => AncienBuquage::de($entite)->where('pg_id', $pgId)
                ->orderByDesc('effectue_le')->orderByDesc('id')->limit($limite)->get()
                ->map(fn (AncienBuquage $b) => ['entite' => $entite, 'ligne' => $b]))
            ->sortByDesc(fn (array $l) => $l['ligne']->effectue_le->getTimestamp() * 1000000 + $l['ligne']->id)
            ->take($limite)->values();
    }

    /**
     * Parmi ces mouvements, ceux qui ont été annulés (clés « entité-mouvement »).
     *
     * @param  Collection<int, Mouvement>  $mouvements
     * @return Collection<string, int>
     */
    public function annules(Collection $mouvements): Collection
    {
        return $mouvements->groupBy(fn (Mouvement $m) => $m->entite->value)
            ->flatMap(fn (Collection $groupe, int $entite) => Mouvement::de(Entite::from($entite))
                ->whereIn('annule_mouvement_id', $groupe->pluck('id'))->pluck('annule_mouvement_id')
                ->map(fn ($id) => $entite.'-'.$id))
            ->flip();
    }
}
