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
 * rallonge. Le dessin et la 3D se passent dans le navigateur (resources/js/biaude.js) ;
 * seules les apparences enregistrées vont sur le compte du PG (Biaude\Apparences).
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
                'apparences' => [
                    'liste' => route('qveur.biaude.apparences'),
                    'une' => route('qveur.biaude.apparences.voir', ['apparence' => '__ID__']),
                ],
            ],
        ]);
    }
}
