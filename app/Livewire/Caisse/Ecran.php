<?php

namespace App\Livewire\Caisse;

use App\Domaines\Caisse\Caisse;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Écran caisse, en mode kiosque (§ 2.3 et § 7.1). Aucun accès aux comptes.
 * L'écran de buquage (panier, PIN, annulation 10 s…) arrive à l'étape 2.
 */
#[Layout('components.layouts.caisse')]
#[Title('Caisse')]
class Ecran extends Component
{
    #[Locked]
    public int $caisseId;

    public function mount(): void
    {
        $this->caisseId = request()->attributes->get('caisse')->id;
    }

    public function render()
    {
        return view('ecrans.caisse.ecran', ['caisse' => Caisse::with('pians')->findOrFail($this->caisseId)]);
    }
}
