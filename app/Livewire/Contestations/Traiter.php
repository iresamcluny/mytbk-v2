<?php

namespace App\Livewire\Contestations;

use App\Domaines\Contestations\Contestation;
use App\Domaines\Contestations\ContestationRefusee;
use App\Domaines\Contestations\Contestations;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Côté trésorier : les contestations ouvertes et en retard des entités dont
 * il est trésorier. Accepter (contre-écriture), refuser (réponse obligatoire),
 * rouvrir un refus (§ 3.12).
 */
#[Title('Contestations')]
class Traiter extends Component
{
    /** @var array<int|string, string> */
    public array $reponses = [];

    public ?string $erreur = null;

    public function mount(Contestations $contestations): void
    {
        abort_unless($contestations->entitesDuTresorier(Auth::user()) !== [], 403, 'Réservé au trésorier.');
    }

    private function agir(callable $action): void
    {
        $this->erreur = null;
        try {
            $action();
        } catch (ContestationRefusee $e) {
            $this->erreur = $e->getMessage();
        }
    }

    public function accepter(int $id, Contestations $contestations): void
    {
        $this->agir(function () use ($id, $contestations) {
            $contestations->accepter(Auth::user(), Contestation::findOrFail($id), $this->reponses[$id] ?? null);
            unset($this->reponses[$id]);
            session()->flash('message', 'Contestation acceptée : le buquage est annulé par contre-écriture.');
        });
    }

    public function refuser(int $id, Contestations $contestations): void
    {
        $this->agir(function () use ($id, $contestations) {
            $contestations->refuser(Auth::user(), Contestation::findOrFail($id), $this->reponses[$id] ?? '');
            unset($this->reponses[$id]);
        });
    }

    public function rouvrir(int $id, Contestations $contestations): void
    {
        $this->agir(fn () => $contestations->rouvrir(Auth::user(), Contestation::findOrFail($id)));
    }

    public function render(Contestations $contestations)
    {
        $entites = $contestations->entitesDuTresorier(Auth::user());
        abort_if($entites === [], 403);

        return view('ecrans.contestations.traiter', [
            'parEntite' => collect($entites)->map(fn ($e) => [
                'entite' => $e,
                'ouvertes' => $contestations->aTraiter($e),
                'traitees' => $contestations->traitees($e),
            ]),
        ]);
    }
}
