<?php

namespace App\Livewire\Caisse;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Caisse\BuquageRefuse;
use App\Domaines\Caisse\Caisse;
use App\Domaines\Caisse\EnrolementCaisse;
use App\Domaines\Caisse\PinBloque;
use App\Domaines\Caisse\PinServeur;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

/**
 * Écran caisse du PC du bar, en mode kiosque (§ 2.3 et § 7.1).
 * Aucun accès aux comptes : on buque, et le PIN du serveur est demandé à
 * chaque validation. Toute la logique est dans EcranDeBuquage.
 */
#[Layout('components.layouts.caisse')]
#[Title('Caisse')]
class Ecran extends EcranDeBuquage
{
    public function mount(): void
    {
        // Le middleware poste.caisse a déjà vérifié le PC ; on relit son cookie.
        $caisse = app(EnrolementCaisse::class)->caisseDuJeton(request()->cookie(EnrolementCaisse::COOKIE));
        abort_unless($caisse instanceof Caisse, 403, 'Ce PC n’est pas enregistré comme caisse.');
        $this->caisseId = $caisse->id;
        $this->piansId = $caisse->pians_id;
    }

    public function pinRequis(): bool
    {
        return true;
    }

    /**
     * Le cookie du PC est revérifié à chaque action : un PC retiré entre-temps
     * ne buque plus, même avec la page encore ouverte.
     */
    protected function contexte(): array
    {
        $caisse = app(EnrolementCaisse::class)->caisseDuJeton(request()->cookie(EnrolementCaisse::COOKIE));

        if (! $caisse instanceof Caisse || $caisse->id !== $this->caisseId) {
            abort(403, 'Ce PC n’est plus enregistré comme caisse.');
        }

        return [$caisse->pians, $caisse];
    }

    protected function serveur(?string $pin): Pg
    {
        [$bar, $caisse] = $this->contexte();

        try {
            $serveur = app(PinServeur::class)->identifier((string) $pin, $caisse);
        } catch (PinBloque $e) {
            throw new BuquageRefuse($e->getMessage());
        }

        if (! $serveur) {
            throw new BuquageRefuse('PIN faux.');
        }

        return $serveur;
    }
}
