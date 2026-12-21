<?php

namespace App\Livewire\Aide;

use App\Domaines\Aide\Tutos;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Page Aide : tous les tutos en PDF, rangés par famille. */
#[Title('Aide')]
class ListeDesTutos extends Component
{
    public function render(Tutos $tutos)
    {
        return view('ecrans.aide.tutos', [
            'familles' => $tutos->parFamille(),
            'titres' => Tutos::FAMILLES,
        ]);
    }
}
