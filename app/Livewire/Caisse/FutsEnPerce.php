<?php

namespace App\Livewire\Caisse;

use App\Domaines\Pians\Pians;
use App\Domaines\Stock\Futs;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * La bande des fûts sous l'en-tête de la caisse : pour chaque sorte de fût
 * du bar, ce qu'il reste en perce, pour préparer le changement. Discrète,
 * mise à jour toutes les 30 s (et à chaque rafraîchissement de la caisse).
 */
class FutsEnPerce extends Component
{
    #[Locked]
    public int $barId;

    /**
     * La caisse prévient (fût déclaré vide, buquage fait) : on se redessine
     * tout de suite, sans attendre les 30 s ni recharger la page.
     */
    #[On('futs-modifies')]
    public function actualiser(): void {}

    public function render(Futs $futs)
    {
        $bar = Pians::findOrFail($this->barId);

        return view('ecrans.caisse.futs-en-perce', [
            // Un fût sans fût en perce ni réserve n'a rien à montrer.
            'futs' => $futs->etat($bar)->filter(fn ($l) => $l['etat'] !== 'aucun' || $l['enReserve'] > 0)->values(),
        ]);
    }
}
