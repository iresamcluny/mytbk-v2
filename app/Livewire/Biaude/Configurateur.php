<?php

namespace App\Livewire\Biaude;

use App\Domaines\Biaude\FichiersBiaude;
use App\Domaines\Biaude\PageBiaude;
use App\Domaines\Droits\Permission;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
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
    /** La biaude du Zagrisoscope dont on reprend les galons et les couleurs (« S'inspirer »). */
    #[Url]
    public ?int $inspiration = null;

    public function mount(): void
    {
        abort_unless(Auth::user()->aLaPermission(Permission::VoirQveur) || Auth::user()->estAdminIresam(), 403);
    }

    public function render(FichiersBiaude $fichiers, PageBiaude $page)
    {
        return view('ecrans.biaude.configurateur', [
            'installe' => $fichiers->installe(),
            'options' => $page->pour(Auth::user(), $this->inspiration),
        ]);
    }
}
