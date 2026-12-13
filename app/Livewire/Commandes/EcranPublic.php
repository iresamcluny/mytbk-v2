<?php

namespace App\Livewire\Commandes;

use App\Domaines\Commandes\Commandes;
use App\Domaines\Commandes\ServiceCommandes;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * L'écran public des numéros prêts (§ 5, point 3, en option) : un écran de la
 * salle, sans connexion, à une adresse secrète que la cuisine crée et peut
 * changer ou couper. Il n'affiche que des numéros de ticket, jamais un nom
 * ni un montant.
 */
#[Layout('components.layouts.caisse')]
#[Title('Commandes prêtes')]
class EcranPublic extends Component
{
    #[Locked]
    public string $jeton = '';

    public function mount(string $jeton): void
    {
        $this->jeton = $jeton;
        $this->service();
    }

    public function render(Commandes $commandes)
    {
        $service = $this->service();

        return view('ecrans.commandes.ecran-public', [
            'service' => $service->pians,
            'numeros' => $commandes->numerosPourLEcranPublic($service->pians),
        ]);
    }

    /** Une adresse coupée ou changée ne montre plus rien : la page n'existe plus. */
    private function service(): ServiceCommandes
    {
        abort_if($this->jeton === '', 404);

        return ServiceCommandes::with('pians')->where('jeton_ecran', $this->jeton)->firstOrFail();
    }
}
