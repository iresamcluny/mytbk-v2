<?php

namespace App\Livewire\Rgpd;

use App\Domaines\Navigation\PageVoulue;
use App\Domaines\Rgpd\Charte;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Première connexion, ou nouvelle version de la charte : le PG la lit et
 * l'accepte avant d'accéder au site (§ 2.7). Il peut aussi se déconnecter.
 */
#[Title('Charte MyTBK')]
#[Layout('components.layouts.page')]
class AccepterCharte extends Component
{
    public function accepter(Charte $charte): void
    {
        $charte->accepter(Auth::user());

        $this->redirect(PageVoulue::adresse(), navigate: true);
    }

    public function render()
    {
        return view('ecrans.rgpd.accepter-charte', [
            'premiereFois' => ! DB::table('acceptations_charte')->where('pg_id', Auth::id())->exists(),
        ]);
    }
}
