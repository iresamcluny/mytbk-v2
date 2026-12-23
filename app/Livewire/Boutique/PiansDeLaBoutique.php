<?php

namespace App\Livewire\Boutique;

use App\Domaines\Boutique\Boutique;
use App\Domaines\Droits\ModeService;
use App\Domaines\Droits\Permission;
use App\Domaines\Pians\Pians;
use Illuminate\Support\Facades\Auth;

/**
 * Le pian's dont on gère l'e-boutique : celui du rôle en mode service (avec
 * « gérer l'e-boutique »; un rôle sans pian's qui a cette permission gère
 * celui qui tient l'e-boutique), ou, pour un admin iresam qui n'a le rôle d'aucun
 * bar, le pian's qui tient l'e-boutique.
 *
 * Chaque refus dit ce qui manque (rôle, permission du niveau, réglage du
 * pian's) : l'erreur 403 seule ne dirait pas quoi activer.
 */
trait PiansDeLaBoutique
{
    protected function piansDeLaBoutique(): Pians
    {
        if (Auth::user()->estAdminIresam()) {
            $pians = app(Boutique::class)->pians();
            abort_unless($pians, 404, 'Aucun pian’s ne tient l’e-boutique : active « Tient l’e-boutique » dans Bars et caisses.');

            return $pians;
        }

        $appartenance = app(ModeService::class)->actif(Auth::user());
        abort_unless($appartenance, 403, 'Passe en mode service avec le rôle du C-vis.');

        // Un rôle lié à un pian's gère ce pian's ; un rôle sans pian's (rôle d'annuaire) qui a la permission gère celui qui tient l'e-boutique.
        $pians = $appartenance->role->pians ?? app(Boutique::class)->pians();
        abort_unless($pians && $pians->actif, 403, 'Ce rôle n’est lié à aucun pian’s qui tient l’e-boutique : prends le rôle du C-vis.');
        abort_unless(
            in_array(Permission::GererBoutique->value, $appartenance->niveau->permissions, true),
            403,
            'Ton niveau n’a pas la permission « '.Permission::GererBoutique->libelle().' » : un admin l’autorise sur le rôle, puis le chef² la donne au niveau.',
        );
        abort_unless($pians->boutique, 403, 'Ce pian’s n’est pas réglé comme tenant l’e-boutique : un admin active « Tient l’e-boutique » dans Bars et caisses.');

        return $pians;
    }
}
