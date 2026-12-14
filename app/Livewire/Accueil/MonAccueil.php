<?php

namespace App\Livewire\Accueil;

use App\Domaines\Accueil\PersonnalisationAccueil;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * « Mon accueil » : le PG choisit ses raccourcis (et leur ordre) et les blocs
 * qu'il veut voir sur son accueil. Rien n'est enregistré avant « Enregistrer »,
 * et « Tout remettre » revient à l'accueil d'origine.
 */
#[Title('Mon accueil')]
class MonAccueil extends Component
{
    /** @var list<string> Raccourcis choisis, dans l'ordre. */
    public array $raccourcis = [];

    public string $disposition = 'boutons';

    /** @var list<string> Blocs cachés. */
    public array $blocsCaches = [];

    public function mount(PersonnalisationAccueil $accueil): void
    {
        $this->raccourcis = $accueil->choisis(Auth::user());
        $this->blocsCaches = array_values((array) Auth::user()->accueil_blocs_caches);
        $this->disposition = $accueil->disposition(Auth::user());
    }

    public function ajouter(string $cle, PersonnalisationAccueil $accueil): void
    {
        if (array_key_exists($cle, $accueil->proposes(Auth::user())) && ! in_array($cle, $this->raccourcis, true)) {
            $this->raccourcis[] = $cle;
        }
    }

    public function retirer(string $cle): void
    {
        $this->raccourcis = array_values(array_diff($this->raccourcis, [$cle]));
    }

    public function monter(int $position): void
    {
        if ($position > 0 && isset($this->raccourcis[$position])) {
            [$this->raccourcis[$position - 1], $this->raccourcis[$position]] = [$this->raccourcis[$position], $this->raccourcis[$position - 1]];
        }
    }

    public function descendre(int $position): void
    {
        $this->monter($position + 1);
    }

    public function toutRemettre(): void
    {
        $this->raccourcis = [];
        $this->blocsCaches = [];
        $this->disposition = 'boutons';
    }

    public function enregistrer(PersonnalisationAccueil $accueil): void
    {
        $accueil->enregistrer(Auth::user(), $this->raccourcis, $this->blocsCaches, $this->disposition);
        $this->raccourcis = $accueil->choisis(Auth::user()->refresh());

        session()->flash('message', 'Ton accueil est enregistré.');
        $this->dispatch('enregistre');
    }

    public function render(PersonnalisationAccueil $accueil)
    {
        $pg = Auth::user();
        $catalogue = $accueil->catalogue();

        return view('ecrans.accueil.mon-accueil', [
            'catalogue' => $catalogue,
            // Ceux qu'il a mis dans sa liste (même s'ils ne sont plus ouverts : il peut les retirer).
            'choisis' => $this->raccourcis,
            'proposes' => array_diff_key($accueil->proposes($pg), array_flip($this->raccourcis)),
            'blocs' => PersonnalisationAccueil::BLOCS,
            'dispositions' => PersonnalisationAccueil::DISPOSITIONS,
        ]);
    }
}
