<?php

namespace App\Livewire\Mytbk;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\GestionComptes;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Mon compte : infos, se mettre « sans alcool » (§ 2.6), se bloquer (§ 2.5).
 * Ces deux actions sont à sens unique : pour revenir en arrière, on passe par
 * un admin iresam.
 */
#[Title('Mon compte')]
class MonCompte extends Component
{
    public function passerSansAlcool(GestionComptes $comptes): void
    {
        $comptes->passerSansAlcoolSoiMeme(Auth::user());
        session()->flash('message', 'Ton compte est maintenant « sans alcool ».');
    }

    public function seBloquer(GestionComptes $comptes): void
    {
        $comptes->seBloquer(Auth::user());
        session()->flash('message', 'Ton compte est bloqué. Pour le débloquer, contacte l’I-Resam.');
    }

    public function render()
    {
        return view('ecrans.mytbk.mon-compte', ['pg' => Auth::user()->fresh(), 'bloque' => Auth::user()->etat === EtatCompte::Bloque]);
    }
}
