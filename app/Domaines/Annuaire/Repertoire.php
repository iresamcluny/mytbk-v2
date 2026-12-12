<?php

namespace App\Domaines\Annuaire;

use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Role;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * L'annuaire : qui est dans quel rôle, et qui est cette personne.
 *
 * Un rôle sans aucun droit (une ancienne « boquette ») y apparaît comme les
 * autres : le grade du PG dans le rôle est son niveau (chef², boul'ss…).
 * Lecture seule : on change les membres dans la gestion des rôles.
 */
class Repertoire
{
    public const PAR_GRADE = 'grade';

    public const PAR_PROMO = 'promo';

    /**
     * Les rôles (avec leurs membres triés) dont le nom contient le texte, ou tous.
     *
     * @return Collection<int, Role>
     */
    public function roles(?string $texte = null, string $tri = self::PAR_GRADE): Collection
    {
        $roles = Role::query()
            ->when(trim((string) $texte) !== '', fn (Builder $q) => $q->where('nom', 'like', '%'.trim((string) $texte).'%'))
            ->with(['membres.pg', 'membres.niveau'])
            ->orderBy('nom')
            ->get();

        foreach ($roles as $role) {
            $role->setRelation('membres', $this->trier($role->membres->filter(fn (MembreRole $m) => ! $m->pg->anonymise_le), $tri));
        }

        return $roles;
    }

    /**
     * Les personnes qui correspondent à la recherche (buque, fam's, nom, prénom, prom's…), avec leurs rôles.
     *
     * @return Collection<int, Pg>
     */
    public function personnes(string $texte, string $tri = self::PAR_PROMO, int $limite = 30): Collection
    {
        if (trim($texte) === '') {
            return collect();
        }

        $personnes = Pg::query()
            ->whereNull('anonymise_le')
            ->recherche($texte)
            ->with('appartenances.role', 'appartenances.niveau')
            ->get();

        return $personnes
            ->sort(fn (Pg $a, Pg $b) => $this->comparerPromo($a, $b))
            ->take($limite)
            ->values();
    }

    /**
     * @param  Collection<int, MembreRole>  $membres
     * @return Collection<int, MembreRole>
     */
    private function trier(Collection $membres, string $tri): Collection
    {
        return $membres->sort(function (MembreRole $a, MembreRole $b) use ($tri) {
            $grade = $a->niveau->rang <=> $b->niveau->rang;
            $promo = $this->comparerPromo($a->pg, $b->pg);

            return $tri === self::PAR_PROMO
                ? ($promo ?: $grade ?: strcmp($a->pg->nomAffiche(), $b->pg->nomAffiche()))
                : ($grade ?: $promo ?: strcmp($a->pg->nomAffiche(), $b->pg->nomAffiche()));
        })->values();
    }

    /** Prom's la plus récente d'abord, puis fam's, puis nom. */
    private function comparerPromo(Pg $a, Pg $b): int
    {
        return ((int) $b->promo <=> (int) $a->promo)
            ?: ((int) $a->fams <=> (int) $b->fams)
            ?: strcmp($a->nomAffiche(), $b->nomAffiche());
    }
}
