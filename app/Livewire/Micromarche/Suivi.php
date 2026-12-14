<?php

namespace App\Livewire\Micromarche;

use App\Domaines\Amphis\Horloge;
use App\Domaines\Droits\ModeService;
use App\Domaines\Droits\Permission;
use App\Domaines\Micromarche\EcartsInventaire;
use App\Domaines\Micromarche\Micromarche;
use App\Domaines\Reglages\Reglages;
use App\Domaines\Stock\Stock;
use App\Livewire\Service\BarDuModeService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Le suivi du micromarché pour son gestionnaire (rôle du pian's en mode
 * service, permission « Gérer le stock ») : ce qui se vend, ce qui manque,
 * et surtout l'écart des inventaires dans le temps (§ 5 ter).
 *
 * Lecture seule. Réception, inventaire et stock restent dans les écrans du
 * domaine Stock.
 */
#[Title('Suivi du micromarché')]
class Suivi extends Component
{
    use BarDuModeService;

    public function render(Micromarche $micromarche, EcartsInventaire $ecarts, Stock $stock)
    {
        $bar = $this->barAutorise(Permission::GererStock);
        abort_unless($bar->libre_service, 403, 'Cet écran est celui d’un pian’s en libre-service (le micromarché).');

        $permissions = app(ModeService::class)->actif(Auth::user())->niveau->permissions;

        return view('ecrans.micromarche.suivi', [
            'bar' => $bar,
            'ouvert' => $micromarche->ouvert(),
            'ventes' => [
                'Aujourd’hui' => $micromarche->ventes($bar, Horloge::debutDuJour(Horloge::aujourdhui())),
                '7 derniers jours' => $micromarche->ventes($bar, Horloge::debutDuJour(Horloge::local(now())->subDays(6))),
                '30 derniers jours' => $micromarche->ventes($bar, Horloge::debutDuJour(Horloge::local(now())->subDays(29))),
            ],
            'releves' => $ecarts->releves($bar),
            'seuil' => (int) Reglages::valeur('micromarche.ecart_alerte_pourcent'),
            'aRacheter' => $stock->listeDeCourses($bar)->count(),
            'peutImprimer' => in_array(Permission::GererProduits->value, $permissions, true),
        ]);
    }
}
