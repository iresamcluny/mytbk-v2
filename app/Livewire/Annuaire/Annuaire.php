<?php

namespace App\Livewire\Annuaire;

use App\Domaines\Annuaire\CarteContact;
use App\Domaines\Annuaire\Repertoire;
use App\Domaines\Annuaire\Telephone;
use App\Domaines\Droits\Role;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Annuaire : qui est dans quel rôle, et les coordonnées des personnes.
 * Ouvert à tout PG connecté (le téléphone masqué par son PG n'apparaît pas).
 * En tête : les Vcards des prom's et des rôles cochés, en un seul fichier.
 */
#[Title('Annuaire & Vcard')]
class Annuaire extends Component
{
    #[Url]
    public string $recherche = '';

    /** « pertinence » (seulement avec une recherche), « grade » ou « promo ». */
    #[Url]
    public string $tri = Repertoire::PERTINENCE;

    /** @var list<int> rôles déjà dépliés : leurs membres sont dans la page */
    #[Locked]
    public array $deplies = [];

    /** Les membres d'un rôle n'arrivent que quand on le déplie. */
    public function deplier(int $role): void
    {
        $this->deplies = array_values(array_unique([...$this->deplies, $role]));
    }

    /** Une recherche qui commence se classe par pertinence ; une recherche effacée revient au grade. */
    public function updatingRecherche(string $nouvelle): void
    {
        if (trim($nouvelle) === '') {
            $this->tri = $this->tri === Repertoire::PERTINENCE ? Repertoire::PAR_GRADE : $this->tri;
        } elseif (trim($this->recherche) === '' && $this->tri === Repertoire::PAR_GRADE) {
            $this->tri = Repertoire::PERTINENCE;
        }
    }

    public function render(Repertoire $repertoire, Telephone $telephones, CarteContact $cartes)
    {
        $recherche = trim($this->recherche);
        $tri = in_array($this->tri, [Repertoire::PERTINENCE, Repertoire::PAR_GRADE, Repertoire::PAR_PROMO], true) ? $this->tri : Repertoire::PERTINENCE;
        // Sans recherche il n'y a pas de pertinence : la liste des rôles se classe par grade
        // (et le sélecteur le montre).
        if ($recherche === '' && $tri === Repertoire::PERTINENCE) {
            $tri = Repertoire::PAR_GRADE;
        }
        $this->tri = $tri;

        return view('ecrans.annuaire.annuaire', [
            'promos' => $cartes->promos(),
            'rolesPourVcards' => Role::query()->dansAnnuaire()->orderBy('nom')->get(['id', 'nom']),
            'resultats' => $recherche === '' ? null : $repertoire->resultats($recherche, $tri),
            'roles' => $recherche === '' ? $repertoire->roles($tri, $this->deplies) : collect(),
            'telephones' => $telephones,
            'repertoire' => $repertoire,
            'recherche' => $recherche,
            'tri' => $tri,
        ]);
    }
}
