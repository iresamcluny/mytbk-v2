<?php

namespace App\Livewire\Commandes;

use App\Domaines\Commandes\Commandes;
use App\Domaines\Droits\Permission;
use App\Livewire\Service\BarDuModeService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Le bilan d'une journée de service burger (§ 5) : tickets, argent, ce qui
 * s'est vendu, annulations, attente. On peut remonter les jours un par un.
 * Toute la logique est dans Commandes::bilan.
 */
#[Title('Bilan du service')]
class Bilan extends Component
{
    use BarDuModeService;

    /** La journée de service affichée (Y-m-d). */
    public string $jour = '';

    public function mount(Commandes $commandes): void
    {
        $this->barAutorise(Permission::Cuisine);
        $this->jour = $commandes->jourDeService();
    }

    public function veille(): void
    {
        $this->jour = Carbon::parse($this->jour)->subDay()->toDateString();
    }

    public function lendemain(Commandes $commandes): void
    {
        $this->jour = min($commandes->jourDeService(), Carbon::parse($this->jour)->addDay()->toDateString());
    }

    public function aujourdhui(Commandes $commandes): void
    {
        $this->jour = $commandes->jourDeService();
    }

    public function render(Commandes $commandes)
    {
        $service = $this->barAutorise(Permission::Cuisine);
        $jour = preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->jour) ? $this->jour : $commandes->jourDeService();

        return view('ecrans.commandes.bilan', [
            'service' => $service,
            'bilan' => $commandes->bilan($service, Auth::user(), $jour),
            'estAujourdhui' => $jour === $commandes->jourDeService(),
            'dateLisible' => Carbon::parse($jour)->locale('fr')->translatedFormat('l j F Y'),
        ]);
    }
}
