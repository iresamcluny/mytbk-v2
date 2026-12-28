<?php

namespace App\Livewire\Annonces;

use App\Domaines\Annonces\Annonces;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Toutes les annonces en ligne, les importantes d'abord. Ceux qui publient y trouvent le lien vers la gestion. */
#[Title('Annonces')]
class Liste extends Component
{
    public function render(Annonces $annonces)
    {
        return view('ecrans.annonces.liste', [
            'annonces' => $annonces->enLigne(Auth::user()),
            'peutGerer' => Gate::allows('gerer-annonces'),
        ]);
    }
}
