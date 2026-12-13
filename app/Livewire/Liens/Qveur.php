<?php

namespace App\Livewire\Liens;

use App\Domaines\Annuaire\CarteContact;
use App\Domaines\Droits\Permission;
use App\Domaines\Reglages\Reglages;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Page Qveur : Qveur, Cloud, Films, polices Trad's, V-cards des prom's (générées depuis l'annuaire). */
#[Title('Qveur')]
class Qveur extends Component
{
    public function mount(): void
    {
        abort_unless(Auth::user()->aLaPermission(Permission::VoirQveur) || Auth::user()->estAdminIresam(), 403);
    }

    public function render(CarteContact $cartes)
    {
        return view('ecrans.liens.qveur', [
            'lien' => Reglages::valeur('qveur.lien'),
            'motDePasse' => Reglages::valeur('qveur.mot_de_passe'),
            'lienCloud' => Reglages::valeur('qveur.lien_cloud'),
            'lienFilms' => Reglages::valeur('qveur.lien_films'),
            'filmsIdentifiant' => Reglages::valeur('qveur.films_identifiant'),
            'filmsMotDePasse' => Reglages::valeur('qveur.films_mot_de_passe'),
            'promos' => $cartes->promos(),
        ]);
    }
}
