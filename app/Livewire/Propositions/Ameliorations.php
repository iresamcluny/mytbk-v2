<?php

namespace App\Livewire\Propositions;

use App\Domaines\Propositions\Proposition;
use App\Domaines\Propositions\PropositionRefusee;
use App\Domaines\Propositions\Propositions;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Proposer une amélioration, et lire celles qu'on reçoit (droits vérifiés par le domaine). */
#[Title('Proposer une amélioration')]
class Ameliorations extends Component
{
    public string $destinataire = '';

    public string $texte = '';

    /** @var array<int|string, string> */
    public array $reponses = [];

    public ?string $erreur = null;

    public ?string $erreurReception = null;

    public function envoyer(Propositions $propositions): void
    {
        $this->erreur = null;
        try {
            $propositions->proposer(Auth::user(), $this->destinataire === '' ? null : (int) $this->destinataire, $this->texte);
            $this->reset('texte', 'destinataire');
            session()->flash('message', 'Proposition envoyée. Merci !');
        } catch (PropositionRefusee $e) {
            $this->erreur = $e->getMessage();
        }
    }

    public function traiter(int $id, Propositions $propositions): void
    {
        $this->erreurReception = null;
        try {
            $propositions->traiter(Auth::user(), $id, $this->reponses[$id] ?? null);
        } catch (PropositionRefusee $e) {
            $this->erreurReception = $e->getMessage();
        }
        unset($this->reponses[$id]);
    }

    public function render(Propositions $propositions)
    {
        $pg = Auth::user();

        return view('ecrans.propositions.ameliorations', [
            'roles' => $propositions->rolesDestinataires(),
            'miennes' => Proposition::query()->with('role')->where('pg_id', $pg->id)->latest('id')->limit(20)->get(),
            // Les non traitées d'abord.
            'recues' => $propositions->peutRecevoir($pg)
                ? $propositions->recues($pg)->with(['role', 'auteur'])->orderByRaw('traitee_le is not null')->latest('id')->limit(100)->get()
                : null,
        ]);
    }
}
