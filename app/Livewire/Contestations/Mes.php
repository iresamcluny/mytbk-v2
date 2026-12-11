<?php

namespace App\Livewire\Contestations;

use App\Domaines\Argent\Entite;
use App\Domaines\Contestations\Contestation;
use App\Domaines\Contestations\ContestationRefusee;
use App\Domaines\Contestations\Contestations;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Côté PG : ses buquages récents qu'il peut contester, et le suivi de ses
 * contestations avec la réponse du trésorier (§ 3.12).
 */
#[Title('Mes contestations')]
class Mes extends Component
{
    /** @var array<string, string> motif, par « entité-mouvement » */
    public array $motifs = [];

    public ?string $erreur = null;

    public function contester(string $entite, int $mouvementId, Contestations $contestations): void
    {
        $this->erreur = null;
        try {
            $contestations->contester(Auth::user(), Entite::from((int) $entite), $mouvementId, $this->motifs["$entite-$mouvementId"] ?? '');
            unset($this->motifs["$entite-$mouvementId"]);
            session()->flash('message', 'Ta contestation est envoyée au trésorier. Il répond sous quelques jours.');
        } catch (ContestationRefusee $e) {
            $this->erreur = $e->getMessage();
        }
    }

    public function retirer(int $id, Contestations $contestations): void
    {
        $this->erreur = null;
        try {
            $contestations->retirer(Auth::user(), Contestation::findOrFail($id));
        } catch (ContestationRefusee $e) {
            $this->erreur = $e->getMessage();
        }
    }

    public function render(Contestations $contestations)
    {
        return view('ecrans.contestations.mes', [
            'contestables' => $contestations->buquagesContestables(Auth::user()),
            'mesContestations' => $contestations->duDemandeur(Auth::user()),
        ]);
    }
}
