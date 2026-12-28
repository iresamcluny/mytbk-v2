<?php

namespace App\Livewire\Annonces;

use App\Domaines\Annonces\Annonce;
use App\Domaines\Annonces\Annonces;
use App\Domaines\Navigation\PageVoulue;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * À la connexion (comme la charte) : une annonce importante à lire avant de
 * continuer. « J'ai lu » la ferme pour de bon (une fois par PG) et montre la
 * suivante, s'il y en a. Le PG peut aussi se déconnecter.
 */
#[Title('Annonce importante')]
#[Layout('components.layouts.page')]
class ALire extends Component
{
    public function mount(Annonces $annonces): void
    {
        if ($annonces->aLire(Auth::user())->isEmpty()) {
            $this->redirect(PageVoulue::adresse(), navigate: true);
        }
    }

    public function jaiLu(int $id, Annonces $annonces): void
    {
        $pg = Auth::user();
        $annonce = Annonce::query()->enLigne()->where('importante', true)->find($id);

        if ($annonce && $annonces->estVise($annonce, $pg)) {
            $annonces->marquerLue($annonce, $pg);
        }

        if ($annonces->aLire($pg)->isEmpty()) {
            $this->redirect(PageVoulue::adresse(), navigate: true);
        }
    }

    public function render(Annonces $annonces)
    {
        $liste = $annonces->aLire(Auth::user());

        return view('ecrans.annonces.a-lire', [
            'annonce' => $liste->first(),
            'total' => $liste->count(),
        ]);
    }
}
