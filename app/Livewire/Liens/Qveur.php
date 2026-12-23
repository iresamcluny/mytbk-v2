<?php

namespace App\Livewire\Liens;

use App\Domaines\Droits\Permission;
use App\Domaines\Reglages\Reglages;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Page « Ressources » : Qveur, Films, Cloud, biaude en 3D, signature gadz, polices Trad’s. Les Vcards des prom's sont dans l'annuaire. */
#[Title('Ressources')]
class Qveur extends Component
{
    public function mount(): void
    {
        abort_unless(Auth::user()->aLaPermission(Permission::VoirQveur) || Auth::user()->estAdminIresam(), 403);
    }

    public function render()
    {
        return view('ecrans.liens.qveur', [
            'lien' => Reglages::valeur('qveur.lien'),
            'motDePasse' => Reglages::valeur('qveur.mot_de_passe'),
            'lienCloud' => Reglages::valeur('qveur.lien_cloud'),
            'lienFilms' => Reglages::valeur('qveur.lien_films'),
            'filmsIdentifiant' => Reglages::valeur('qveur.films_identifiant'),
            'filmsMotDePasse' => Reglages::valeur('qveur.films_mot_de_passe'),
        ]);
    }
}
