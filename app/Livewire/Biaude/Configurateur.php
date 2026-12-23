<?php

namespace App\Livewire\Biaude;

use App\Domaines\Biaude\Bandes;
use App\Domaines\Biaude\Blasons;
use App\Domaines\Biaude\FichiersBiaude;
use App\Domaines\Biaude\Galons;
use App\Domaines\Biaude\Zones;
use App\Domaines\Droits\Permission;
use App\Domaines\Reglages\Reglages;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * « Ma Biaude » (depuis Ressources) : moutarde, zados, col de prom's,
 * rallonge, fanals, bande, poches, zones grises, manches, galons, patchs et pins. Le dessin et
 * la 3D se passent dans le navigateur (resources/js/biaude.js) ; seules les apparences enregistrées vont sur le compte du PG (Biaude\Apparences).
 */
#[Layout('components.layouts.app.plein-ecran')]
#[Title('Ma Biaude')]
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
                'bandes' => Bandes::pourLaPage(),
                'blasons' => Blasons::pourLaPage(),
                'zones' => Zones::noms(),
                'galons' => [
                    'places' => Galons::PLACES,
                    'duCorps' => Galons::PLACES_DU_CORPS,
                    'libres' => Galons::PLACES_LIBRES,
                ],
                'limites' => [
                    'images' => (int) Reglages::valeur('biaude.images_max'),
                    'tranches' => (int) Reglages::valeur('biaude.tranches_max'),
                    'posees' => (int) Reglages::valeur('biaude.posees_max'),
                    'galons' => (int) Reglages::valeur('biaude.galons_max'),
                    'patchs' => (int) Reglages::valeur('biaude.patchs_max'),
                ],
                'apparences' => [
                    'liste' => route('qveur.biaude.apparences'),
                    'une' => route('qveur.biaude.apparences.voir', ['apparence' => '__ID__']),
                ],
            ],
        ]);
    }
}
