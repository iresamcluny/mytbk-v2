<?php

namespace App\Livewire\Biaude;

use App\Domaines\Biaude\FichiersBiaude;
use App\Domaines\Droits\Permission;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * « Ma biaude en 3D » (depuis Ressources) : moutarde, zados, col de prom's et
 * rallonge. Tout se passe dans le navigateur (resources/js/biaude.js) : aucune
 * image, police ou apparence n'est envoyée au serveur.
 */
#[Layout('components.layouts.app.plein-ecran')]
#[Title('Ma biaude en 3D')]
class Configurateur extends Component
{
    public function mount(): void
    {
        abort_unless(Auth::user()->aLaPermission(Permission::VoirQveur) || Auth::user()->estAdminIresam(), 403);
    }

    public function render(FichiersBiaude $fichiers)
    {
        $pg = Auth::user();

        return view('ecrans.biaude.configurateur', [
            'installe' => $fichiers->installe(),
            'options' => [
                'pg' => $pg->id,
                'buque' => (string) $pg->buque,
                'fams' => (string) $pg->fams,
                'fichiers' => $fichiers->adresses(),
            ],
        ]);
    }
}
