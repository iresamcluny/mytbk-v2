<?php

namespace App\Livewire\Mytbk;

use App\Domaines\Caisse\PinServeur;
use App\Domaines\Droits\Permission;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * PIN serveur (§ 2.4) : généré par le système, affiché une seule fois,
 * regénérable. Réservé aux PG qui peuvent buquer quelque part.
 */
#[Title('Mon PIN serveur')]
class MonPin extends Component
{
    public ?string $pinAffiche = null;

    public function generer(PinServeur $pins): void
    {
        abort_unless($this->peutAvoirUnPin(), 403);

        $this->pinAffiche = $pins->generer(Auth::user());
    }

    public function peutAvoirUnPin(): bool
    {
        $pg = Auth::user();

        return $pg->aLaPermission(Permission::Buquer) || $pg->aLaPermission(Permission::ApproLiquideMp);
    }

    public function render()
    {
        return view('ecrans.mytbk.mon-pin', ['pg' => Auth::user()]);
    }
}
