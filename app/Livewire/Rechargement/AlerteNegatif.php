<?php

namespace App\Livewire\Rechargement;

use App\Domaines\Rechargement\AlerteNegatif as Alerte;
use App\Domaines\Rechargement\RechargementsEnLigne;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * L'alerte de l'accueil : le PG est en négatif, il doit recharger avant
 * l'heure de blocage (ou il est déjà ZK pour ça). Rien s'il ne l'est pas.
 */
class AlerteNegatif extends Component
{
    public function render(Alerte $alerte, RechargementsEnLigne $enLigne)
    {
        return view('ecrans.rechargement.alerte-negatif', [
            'alerte' => $alerte->pour(Auth::user()),
            'enLigne' => $enLigne->ouvert(),
        ]);
    }
}
