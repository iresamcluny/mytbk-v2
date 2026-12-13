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

    #[Url]
    public string $tri = Repertoire::PAR_GRADE;

    public function render(Repertoire $repertoire, Telephone $telephones)
    {
        $tri = in_array($this->tri, [Repertoire::PAR_GRADE, Repertoire::PAR_PROMO], true) ? $this->tri : Repertoire::PAR_GRADE;
        $recherche = trim($this->recherche);

        return view('ecrans.annuaire.annuaire', [
            'roles' => $repertoire->roles($recherche, $tri),
            'personnes' => $repertoire->personnes($recherche),
            'telephones' => $telephones,
            'recherche' => $recherche,
        ]);
    }
}
