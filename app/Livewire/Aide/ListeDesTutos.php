<?php

namespace App\Livewire\Aide;

use App\Domaines\Aide\Tutos;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Page Aide : les tutos en PDF des rôles du PG connecté, rangés par famille. */
#[Title('Aide')]
class ListeDesTutos extends Component
{
    public function render(Tutos $tutos)
    {
        return view('ecrans.aide.tutos', [
            'familles' => $tutos->parFamille(auth()->user()),
            'titres' => Tutos::FAMILLES,
        ]);
    }
}
