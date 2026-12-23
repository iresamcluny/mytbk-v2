<?php

namespace App\Livewire\Boutique;

use App\Domaines\Boutique\Boutique;
use App\Domaines\Droits\Permission;
use App\Domaines\Pians\Pians;
use App\Livewire\Service\BarDuModeService;
use Illuminate\Support\Facades\Auth;

/**
 * Le pian's dont on gère l'e-boutique : celui du rôle en mode service (avec
 * « gérer l'e-boutique »), ou, pour un admin iresam qui n'a le rôle d'aucun
 * bar, le pian's qui tient l'e-boutique.
 */
trait PiansDeLaBoutique
{
    use BarDuModeService;

    protected function piansDeLaBoutique(): Pians
    {
        if (Auth::user()->estAdminIresam()) {
            $pians = app(Boutique::class)->pians();
            abort_unless($pians, 404, 'Aucun pian’s ne tient l’e-boutique.');

            return $pians;
        }

        $pians = $this->barAutorise(Permission::GererBoutique);
        abort_unless($pians->boutique, 403, 'Ce pian’s ne tient pas d’e-boutique.');

        return $pians;
    }
}
