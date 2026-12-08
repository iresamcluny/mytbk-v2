<?php

namespace App\Livewire\Service;

use App\Domaines\Droits\ModeService;
use App\Domaines\Droits\Permission;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Mode service (§ 2.2) : les outils du rôle choisi. Les outils eux-mêmes
 * (buqueur, panneau harpag's, trésorerie…) arrivent aux étapes suivantes.
 */
#[Title('Mode service')]
class Tableau extends Component
{
    public function render(ModeService $mode)
    {
        $appartenance = $mode->actif(Auth::user());

        if (! $appartenance) {
            $this->redirectRoute('accueil');

            return view('ecrans.service.tableau', ['appartenance' => null, 'permissions' => []]);
        }

        return view('ecrans.service.tableau', [
            'appartenance' => $appartenance,
            'permissions' => Permission::depuisCodes($appartenance->niveau->permissions),
        ]);
    }
}
