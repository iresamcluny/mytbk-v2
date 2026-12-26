<?php

namespace App\Livewire\Biaude;

use App\Domaines\Biaude\ApparenceBiaude;
use App\Domaines\Biaude\Apparences;
use App\Domaines\Biaude\FichiersBiaude;
use App\Domaines\Biaude\PageBiaude;
use App\Domaines\Biaude\PartagesBiaude;
use App\Domaines\Droits\Permission;
use App\Domaines\Reglages\Modules;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Regarder en 3D la biaude qu'un PG montre (lien, ou Zagrisoscope), sans pouvoir la modifier. */
#[Layout('components.layouts.app.plein-ecran')]
#[Title('Biaude partagée')]
class Visionneuse extends Component
{
    #[Locked]
    public ApparenceBiaude $copie;

    public function mount(string $jeton, PartagesBiaude $partages): void
    {
        abort_unless(Auth::user()->aLaPermission(Permission::VoirQveur) || Auth::user()->estAdminIresam(), 403);
        $copie = $partages->trouver($jeton);
        abort_if($copie === null || ($copie->genre === Apparences::GENRE_ZAGRISOSCOPE && ! Modules::actif(Modules::ZAGRISOSCOPE)), 404);
        $this->copie = $copie;
    }

    public function render(FichiersBiaude $fichiers, PageBiaude $page)
    {
        return view('ecrans.biaude.visionneuse', [
            'installe' => $fichiers->installe(),
            'options' => $page->pourVoir($this->copie),
        ]);
    }
}
