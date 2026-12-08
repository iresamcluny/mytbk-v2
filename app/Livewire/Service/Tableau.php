<?php

namespace App\Livewire\Service;

use App\Domaines\Droits\ModeService;
use App\Domaines\Droits\Permission;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Mode service (§ 2.2) : les outils du rôle choisi. Pour l'instant la caisse
 * (Service\Caisse) ; le panneau harpag's, la trésorerie… arrivent ensuite.
 */
#[Title('Mode service')]
class Tableau extends Component
{
    public function render(ModeService $mode)
    {
        $appartenance = $mode->actif(Auth::user());

        if (! $appartenance) {
            $this->redirectRoute('accueil');

            return view('ecrans.service.tableau', ['appartenance' => null, 'permissions' => [], 'peutBuquer' => false]);
        }

        $permissions = Permission::depuisCodes($appartenance->niveau->permissions);

        return view('ecrans.service.tableau', [
            'appartenance' => $appartenance,
            'permissions' => $permissions,
            // La caisse en mode service : un rôle de bar avec la permission de buquer.
            'peutBuquer' => $appartenance->role->pians_id !== null && in_array(Permission::Buquer, $permissions, true),
        ]);
    }
}
