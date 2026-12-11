<?php

namespace App\Livewire\Contestations;

use App\Domaines\Argent\Mouvement;
use App\Domaines\Contestations\ContestationRefusee;
use App\Domaines\Contestations\Contestations;
use App\Domaines\Droits\Permission;
use App\Livewire\Service\BarDuModeService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Côté zident d'un service : les buquages que les harpag's ont faits pour son
 * service, avec la possibilité d'en contester un (§ 4.1 et 3.12).
 */
#[Title('Buquages pour mon service')]
class BuquagesDuService extends Component
{
    use BarDuModeService;

    /** @var array<int|string, string> */
    public array $motifs = [];

    public ?string $erreur = null;

    public function mount(): void
    {
        $this->barAutorise(Permission::ContesterPourLeService);
    }

    public function contester(int $mouvementId, Contestations $contestations): void
    {
        $service = $this->barAutorise(Permission::ContesterPourLeService);
        $this->erreur = null;
        try {
            $mouvement = Mouvement::de($service->entite)->where('pians_id', $service->id)->findOrFail($mouvementId);
            $contestations->contester(Auth::user(), $service->entite, $mouvement->id, $this->motifs[$mouvementId] ?? '');
            unset($this->motifs[$mouvementId]);
            session()->flash('message', 'Contestation envoyée au trésorier.');
        } catch (ContestationRefusee $e) {
            $this->erreur = $e->getMessage();
        }
    }

    public function render(Contestations $contestations)
    {
        $service = $this->barAutorise(Permission::ContesterPourLeService);

        return view('ecrans.contestations.buquages-du-service', [
            'service' => $service,
            'buquages' => $contestations->buquagesDuService($service),
        ]);
    }
}
