<?php

namespace App\Livewire\Sondages;

use App\Domaines\Sondages\Sondage;
use App\Domaines\Sondages\SondageRefuse;
use App\Domaines\Sondages\Sondages;
use App\Domaines\Sondages\StatutSondage;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * La gestion des sondages : mes brouillons et mes propositions (droit
 * « créer »), les sondages à valider et ceux en cours ou terminés (droit
 * « publier »). Chaque ligne mène à la page du sondage (Examiner).
 */
#[Title('Gérer les sondages')]
class Gestion extends Component
{
    public ?string $erreur = null;

    public function mount(Sondages $sondages): void
    {
        abort_unless($sondages->peutGererDesSondages(Auth::user()), 403);
    }

    public function reprendre(int $id, Sondages $sondages): void
    {
        $this->agir(fn () => $sondages->retirerLaProposition(Sondage::findOrFail($id), Auth::user()));
    }

    public function supprimer(int $id, Sondages $sondages): void
    {
        $this->agir(fn () => $sondages->supprimer(Sondage::findOrFail($id), Auth::user()));
    }

    private function agir(callable $action): void
    {
        $this->erreur = null;
        try {
            $action();
        } catch (SondageRefuse $e) {
            $this->erreur = $e->getMessage();
        }
    }

    public function render(Sondages $sondages)
    {
        $pg = Auth::user();
        $publie = $sondages->peutPublier($pg);
        $tous = Sondage::query()
            ->when(! $publie, fn ($q) => $q->where('createur_pg_id', $pg->id))
            ->with('createur')
            ->orderByDesc('updated_at')
            ->get()
            // Celui qui publie ne voit pas les brouillons des autres : ils ne sont pas à lui.
            ->filter(fn (Sondage $s) => $s->createur_pg_id === $pg->id || ! in_array($s->statut, [StatutSondage::Brouillon, StatutSondage::Refuse], true))
            ->values();

        return view('ecrans.sondages.gestion', [
            'peutCreer' => $sondages->peutCreer($pg),
            'peutPublier' => $publie,
            'mesBrouillons' => $tous->filter(fn ($s) => $s->createur_pg_id === $pg->id && in_array($s->statut, [StatutSondage::Brouillon, StatutSondage::Refuse, StatutSondage::Propose], true))->values(),
            'aValider' => $publie ? $tous->filter(fn ($s) => $s->statut === StatutSondage::Propose)->values() : collect(),
            'enCours' => $tous->filter(fn ($s) => $s->estOuvert())->values(),
            'termines' => $tous->filter(fn ($s) => $s->estClos() || $s->statut === StatutSondage::Annule)->values(),
        ]);
    }
}
