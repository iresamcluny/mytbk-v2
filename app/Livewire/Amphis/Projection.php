<?php

namespace App\Livewire\Amphis;

use App\Domaines\Amphis\DroitsAmphis;
use App\Domaines\Amphis\PlageAmphi;
use App\Domaines\Amphis\StatutReservation;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * La page « projection » du PC de l'amphi : l'ordre de passage, et le PDF de
 * chaque présentation, l'un après l'autre (suivant, précédent, flèches du
 * clavier). Réservée au gestionnaire de l'amphi.
 */
#[Layout('components.layouts.projection')]
#[Title('Projection')]
class Projection extends Component
{
    public PlageAmphi $plage;

    public int $position = 0;

    public function mount(PlageAmphi $plage, DroitsAmphis $droits): void
    {
        $this->plage = $plage->load('amphi');
        abort_unless($droits->peutGerer(Auth::user(), $this->plage->amphi), 403);
    }

    public function suivant(): void
    {
        $this->position = min($this->position + 1, max(0, $this->passages()->count() - 1));
    }

    public function precedent(): void
    {
        $this->position = max(0, $this->position - 1);
    }

    public function aller(int $position): void
    {
        $this->position = max(0, min($position, max(0, $this->passages()->count() - 1)));
    }

    public function render()
    {
        $passages = $this->passages();
        // Une réservation annulée pendant la projection ne doit pas laisser l'écran vide.
        $this->position = max(0, min($this->position, $passages->count() - 1));

        return view('ecrans.amphis.projection', [
            'passages' => $passages,
            'courant' => $passages->get($this->position),
        ]);
    }

    /** Les réservations qui passent, dans l'ordre (les annulées n'y sont pas). */
    private function passages()
    {
        return $this->plage->reservations()->whereIn('statut', StatutReservation::occupantes())->with('pg')->get()->values();
    }
}
