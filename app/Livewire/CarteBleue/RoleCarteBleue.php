<?php

namespace App\Livewire\CarteBleue;

use App\Domaines\Argent\Entite;
use App\Domaines\Droits\ModeService;
use App\Domaines\Droits\Permission;
use App\Domaines\Droits\Role;
use Illuminate\Support\Facades\Auth;

/**
 * Pour les écrans de la carte bleue de l'asso, en mode service : le rôle
 * choisi doit être lié à l'entité Asso et donner une des permissions
 * demandées. Revérifié à chaque action.
 */
trait RoleCarteBleue
{
    /** Le rôle choisi en mode service gère-t-il la carte ? (onglets et boutons de gestion) */
    public static function gereAvecCeRole(): bool
    {
        $appartenance = app(ModeService::class)->actif(Auth::user());

        return $appartenance !== null && $appartenance->role->entite === Entite::Asso
            && in_array(Permission::GererCarteBleue->value, $appartenance->niveau->permissions, true);
    }

    protected function roleCb(Permission ...$permissions): Role
    {
        $appartenance = app(ModeService::class)->actif(Auth::user());
        $role = $appartenance?->role;
        $codes = array_map(fn (Permission $p) => $p->value, $permissions);
        $permise = $appartenance && array_intersect($codes, $appartenance->niveau->permissions) !== [];

        abort_unless($role && $role->entite === Entite::Asso && $permise, 403, 'Passe en mode service avec un rôle de l’asso qui gère la carte bleue.');

        return $role;
    }
}
