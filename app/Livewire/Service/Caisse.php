<?php

namespace App\Livewire\Service;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Caisse\BuquageRefuse;
use App\Domaines\Caisse\Buqueur;
use App\Domaines\Droits\ModeService;
use App\Domaines\Droits\Permission;
use App\Domaines\Pians\Pians;
use App\Livewire\Caisse\EcranDeBuquage;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

/**
 * La caisse en mode service (§ 2.2) : un serveur connecté avec son compte
 * buque pour le bar de son rôle, sur son téléphone ou un PC quelconque.
 * Pas de PIN : c'est lui qui sert. Toute la logique est dans EcranDeBuquage.
 */
#[Layout('components.layouts.app.plein-ecran')]
#[Title('Caisse')]
class Caisse extends EcranDeBuquage
{
    public function mount(): void
    {
        $bar = $this->barDuModeService();

        if (! $bar) {
            session()->flash('message', 'Ce rôle ne permet pas de buquer.');
            $this->redirectRoute('service.tableau');

            return;
        }

        $this->piansId = $bar->id;
    }

    public function pinRequis(): bool
    {
        return false;
    }

    protected function contexte(): array
    {
        $bar = $this->barDuModeService();

        if (! $bar || $bar->id !== $this->piansId) {
            abort(403, 'Tu n’es plus en mode service pour ce bar.');
        }

        return [$bar, null];
    }

    protected function serveur(?string $pin): Pg
    {
        return Auth::user();
    }

    /**
     * Le bar du rôle choisi en mode service, si ce rôle permet d'y buquer.
     */
    private function barDuModeService(): ?Pians
    {
        $pg = Auth::user();
        $appartenance = app(ModeService::class)->actif($pg);
        $bar = $appartenance ? app(ModeService::class)->bar($appartenance) : null;

        if (! $bar || ! $bar->actif || ! in_array(Permission::Buquer->value, $appartenance->niveau->permissions, true)) {
            return null;
        }

        try {
            app(Buqueur::class)->verifierServeur($pg, $bar);
        } catch (BuquageRefuse) {
            return null;
        }

        return $bar;
    }
}
