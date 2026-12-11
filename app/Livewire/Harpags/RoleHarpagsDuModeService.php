<?php

namespace App\Livewire\Harpags;

use App\Domaines\Droits\ModeService;
use App\Domaines\Droits\Permission;
use App\Domaines\Droits\Role;
use Illuminate\Support\Facades\Auth;

/**
 * Pour les écrans harpag's en mode service : le rôle choisi (une série,
 * liée à une entité), si ce rôle donne la permission demandée.
 * Revérifié à chaque action (le mode service peut s'arrêter entre-temps).
 */
trait RoleHarpagsDuModeService
{
    protected function roleAutorise(Permission $permission): Role
    {
        $appartenance = app(ModeService::class)->actif(Auth::user());
        $role = $appartenance?->role;
        $permise = $appartenance && in_array($permission->value, $appartenance->niveau->permissions, true);

        abort_unless($role && $role->entite !== null && $permise, 403, 'Passe en mode service avec un rôle de série harpag’s qui le permet.');

        return $role;
    }
}
