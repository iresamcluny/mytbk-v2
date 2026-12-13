<?php

namespace App\Livewire\Sondages;

use App\Domaines\Sondages\Sondages;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * Le rappel de l'accueil : un sondage obligatoire clos qui bloque la conso,
 * ou les sondages en cours auxquels le PG n'a pas voté. Rien s'il n'y a rien à voter.
 */
class Rappel extends Component
{
    public function render(Sondages $sondages)
    {
        $pg = Auth::user();

        return view('ecrans.sondages.rappel', [
            'bloquant' => $sondages->bloquantPour($pg),
            'aVoter' => $sondages->aVoter($pg),
        ]);
    }
}
