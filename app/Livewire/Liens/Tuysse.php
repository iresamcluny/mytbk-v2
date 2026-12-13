<?php

namespace App\Livewire\Liens;

use App\Domaines\Droits\Permission;
use App\Domaines\Reglages\Reglages;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Page Tuysse : lien, règles, comment envoyer ses documents. Les adresses et le mot de passe sont des réglages. */
#[Title('Tuysse')]
class Tuysse extends Component
{
    public function mount(): void
    {
        abort_unless(Auth::user()->aLaPermission(Permission::VoirTuysse) || Auth::user()->estAdminIresam(), 403);
    }

    public function render()
    {
        return view('ecrans.liens.tuysse', [
            'lien' => Reglages::valeur('tuysse.lien'),
            'motDePasse' => Reglages::valeur('tuysse.mot_de_passe'),
            'contact' => Reglages::valeur('tuysse.contact'),
            'lienDrive' => Reglages::valeur('tuysse.lien_drive'),
        ]);
    }
}
