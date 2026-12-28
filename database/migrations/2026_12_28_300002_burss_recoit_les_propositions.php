<?php

use App\Domaines\Droits\Permission;
use App\Domaines\Droits\Role;
use App\Domaines\Historique\Historique;
use Illuminate\Database\Migrations\Migration;

/**
 * Demande d'Adrien (28/12/2026) : ouvrir « Recevoir les propositions » au
 * bureau des élèves. Sans effet si le rôle Bur'ss n'existe pas. Se retire
 * ensuite comme toute permission, dans l'écran du rôle.
 */
return new class extends Migration
{
    public function up(): void
    {
        $role = Role::query()->where('nom', "Bur'ss")->whereNull('pians_id')->first();
        if (! $role) {
            return;
        }

        $code = Permission::RecevoirPropositions->value;
        $avant = $role->permissions_autorisees;
        $role->update(['permissions_autorisees' => array_values(array_unique([...$avant, $code]))]);
        foreach ($role->niveaux()->get() as $niveau) {
            $niveau->update(['permissions' => array_values(array_unique([...$niveau->permissions, $code]))]);
        }

        Historique::noter('role.permissions_autorisees', $role, ['avant' => $avant, 'apres' => $role->permissions_autorisees]);
    }

    public function down(): void {}
};
