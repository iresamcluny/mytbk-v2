<?php

namespace App\Livewire\Service;

use App\Domaines\Droits\ModeService;
use App\Domaines\Droits\Permission;
use App\Domaines\Pians\Pians;
use Illuminate\Support\Facades\Auth;

/**
 * Pour les écrans d'un bar en mode service (gestion des consos, stock) :
 * le bar du rôle choisi, si ce rôle donne la permission demandée.
 * Revérifié à chaque action (le mode service peut s'arrêter entre-temps).
 */
trait BarDuModeService
{
    protected function barAutorise(Permission $permission): Pians
    {
        $appartenance = app(ModeService::class)->actif(Auth::user());
        $bar = $appartenance ? app(ModeService::class)->bar($appartenance) : null;
        $permise = $appartenance && in_array($permission->value, $appartenance->niveau->permissions, true);

        abort_unless($bar && $bar->actif && $permise, 403, 'Passe en mode service pour ton bar, avec un rôle qui le permet.');

        return $bar;
    }
}
