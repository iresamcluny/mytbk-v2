<?php

namespace App\Livewire\Annuaire;

use App\Domaines\Annuaire\Repertoire;
use App\Domaines\Annuaire\Telephone;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Annuaire : qui est dans quel rôle, et les coordonnées des personnes.
 * Ouvert à tout PG connecté (le téléphone masqué par son PG n'apparaît pas).
 */
#[Title('Annuaire')]
class Annuaire extends Component
{
    #[Url]
    public string $recherche = '';

    public function render(Repertoire $repertoire, Telephone $telephones)
    {
        $recherche = trim($this->recherche);

        return view('ecrans.annuaire.annuaire', [
            'roles' => $repertoire->roles($recherche),
            'personnes' => $repertoire->personnes($recherche),
            'telephones' => $telephones,
            'recherche' => $recherche,
        ]);
    }
}
