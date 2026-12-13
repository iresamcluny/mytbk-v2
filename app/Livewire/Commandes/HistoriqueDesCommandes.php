<?php

namespace App\Livewire\Commandes;

use App\Domaines\Commandes\Commandes;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Toutes les commandes du PG connecté (les 50 dernières). */
#[Title('Mes commandes')]
class HistoriqueDesCommandes extends Component
{
    public function render(Commandes $commandes)
    {
        return view('ecrans.commandes.historique', [
            'commandes' => $commandes->historiqueDuPg(Auth::user()),
        ]);
    }
}
