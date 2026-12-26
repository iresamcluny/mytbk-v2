<?php

namespace App\Livewire\Biaude;

use App\Domaines\Biaude\FichiersBiaude;
use App\Domaines\Biaude\PageBiaude;
use App\Domaines\Biaude\PartageBiaude;
use App\Domaines\Biaude\PartagesBiaude;
use App\Domaines\Droits\Permission;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Deux biaudes du Zagrisoscope, côte à côte en 3D. */
#[Layout('components.layouts.app.plein-ecran')]
#[Title('Comparer deux biaudes')]
class Comparaison extends Component
{
    public PartageBiaude $un;

    public PartageBiaude $deux;

    public function mount(PartagesBiaude $partages): void
    {
        abort_unless(Auth::user()->aLaPermission(Permission::VoirQveur) || Auth::user()->estAdminIresam(), 403);
        abort_unless($partages->estMontree($this->un->pg_id) && $partages->estMontree($this->deux->pg_id), 404);
    }

    public function render(FichiersBiaude $fichiers, PageBiaude $page)
    {
        return view('ecrans.biaude.comparaison', [
            'installe' => $fichiers->installe(),
            'biaudes' => [$page->pourVoir($this->un->apparence), $page->pourVoir($this->deux->apparence)],
        ]);
    }
}
