<?php

namespace App\Livewire\Annonces;

use App\Domaines\Annonces\Annonce;
use App\Domaines\Annonces\AnnonceRefusee;
use App\Domaines\Annonces\Annonces;
use App\Domaines\Annonces\StatutAnnonce;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * La gestion des annonces : ce qui est en ligne, les brouillons, ce qui est
 * fini ou retiré. Chaque geste se défait (retirer ↔ remettre en ligne).
 */
#[Title('Gérer les annonces')]
class Gestion extends Component
{
    public ?string $erreur = null;

    public function mount(Annonces $annonces): void
    {
        abort_unless($annonces->peutGerer(Auth::user()), 403);
    }

    public function publier(int $id, Annonces $annonces): void
    {
        $this->agir(fn () => $annonces->publier(Annonce::findOrFail($id), Auth::user()), 'L’annonce est publiée.');
    }

    public function retirer(int $id, Annonces $annonces): void
    {
        $this->agir(fn () => $annonces->retirer(Annonce::findOrFail($id), Auth::user()), 'L’annonce est retirée : tu peux la remettre en ligne.');
    }

    public function supprimer(int $id, Annonces $annonces): void
    {
        $this->agir(fn () => $annonces->supprimer(Annonce::findOrFail($id), Auth::user()), 'L’annonce est supprimée.');
    }

    public function reafficher(int $id, Annonces $annonces): void
    {
        $this->agir(fn () => $annonces->reafficher(Annonce::findOrFail($id), Auth::user()), 'Chacun la reverra à sa prochaine page.');
    }

    private function agir(callable $action, string $message): void
    {
        $this->erreur = null;
        try {
            $action();
            session()->flash('message', $message);
        } catch (AnnonceRefusee $e) {
            $this->erreur = $e->getMessage();
        }
    }

    public function render(Annonces $annonces)
    {
        $toutes = Annonce::query()->with('images', 'auteur')->orderByDesc('id')->get();

        $enLigne = $toutes->filter(fn (Annonce $a) => $a->statut === StatutAnnonce::Publiee && ! $a->terminee());

        return view('ecrans.annonces.gestion', [
            'enLigne' => $enLigne,
            'brouillons' => $toutes->filter(fn (Annonce $a) => $a->statut === StatutAnnonce::Brouillon),
            'finies' => $toutes->filter(fn (Annonce $a) => $a->statut === StatutAnnonce::Retiree || $a->terminee()),
            'lectures' => $enLigne->where('importante', true)->mapWithKeys(fn (Annonce $a) => [$a->id => $annonces->lectures($a)]),
        ]);
    }
}
