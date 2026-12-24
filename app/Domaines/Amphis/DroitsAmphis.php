<?php

namespace App\Domaines\Amphis;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Droits\AppartenancesEnMemoire;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Permission;
use App\Domaines\Droits\Role;
use Illuminate\Support\Collection;

/**
 * Qui gère quel amphi. Tout PG connecté peut réserver ; le gestionnaire d'un
 * amphi est un membre du rôle de l'amphi dont le niveau a la permission
 * « Gérer les amphis ». Un rôle peut gérer plusieurs amphis. Un amphi sans rôle
 * n'est géré que par les admins iresam.
 */
class DroitsAmphis
{
    public function peutGerer(Pg $pg, Amphi $amphi): bool
    {
        if ($pg->estAdminIresam()) {
            return true;
        }

        return $amphi->role_id !== null && $this->rolesGestionnaires($pg)->contains('id', $amphi->role_id);
    }

    /** Gère-t-il au moins un amphi (ou peut-il en créer) ? */
    public function estGestionnaire(Pg $pg): bool
    {
        return $pg->estAdminIresam() || $this->rolesGestionnaires($pg)->isNotEmpty();
    }

    /** @return Collection<int, Role> les rôles où ce PG a la permission de gérer les amphis */
    public function rolesGestionnaires(Pg $pg): Collection
    {
        return app(AppartenancesEnMemoire::class)->de($pg)
            ->filter(fn (MembreRole $m) => in_array(Permission::GererAmphis->value, $m->niveau->permissions, true))
            ->map(fn (MembreRole $m) => $m->role)->unique('id')->values();
    }

    /** @return Collection<int, Amphi> les amphis (actifs ou archivés) que ce PG gère, par nom */
    public function amphisGeres(Pg $pg): Collection
    {
        $requete = Amphi::query()->orderBy('nom');
        if (! $pg->estAdminIresam()) {
            $requete->whereIn('role_id', $this->rolesGestionnaires($pg)->pluck('id'));
        }

        return $requete->get();
    }

    /** Le PDF d'une réservation : à son auteur et au gestionnaire de l'amphi. */
    public function peutVoirLePdf(Pg $pg, ReservationAmphi $reservation): bool
    {
        if ($reservation->pg_id === $pg->id) {
            return true;
        }

        $amphi = $reservation->plage->amphi;

        return $this->peutGerer($pg, $amphi);
    }
}
