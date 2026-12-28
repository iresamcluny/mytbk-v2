<?php

namespace App\Livewire\Annonces;

use App\Domaines\Annonces\Annonces;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * Les annonces de l'accueil : les plus importantes et les plus récentes (3 au
 * plus), avec un lien vers les autres. Rien (pas même un titre) s'il n'y en a pas.
 */
class Bloc extends Component
{
    public const NOMBRE = 3;

    public function render(Annonces $annonces)
    {
        $toutes = $annonces->enLigne(Auth::user());

        return view('ecrans.annonces.bloc', [
            'annonces' => $toutes->take(self::NOMBRE),
            'reste' => max(0, $toutes->count() - self::NOMBRE),
        ]);
    }
}
