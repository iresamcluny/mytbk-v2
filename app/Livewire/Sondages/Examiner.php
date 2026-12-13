<?php

namespace App\Livewire\Sondages;

use App\Domaines\Annuaire\Groupe;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Droits\Role;
use App\Domaines\Sondages\Sondage;
use App\Domaines\Sondages\SondageRefuse;
use App\Domaines\Sondages\Sondages;
use App\Domaines\Sondages\StatutSondage;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * La page de gestion d'un sondage : le valider ou le refuser, le clôturer
 * plus tôt ou l'annuler, suivre la participation, dispenser de voter,
 * exporter. Réservée au créateur et à ceux qui publient.
 */
#[Title('Gérer un sondage')]
class Examiner extends Component
{
    public Sondage $sondage;

    public string $raisonRefus = '';

    public string $raisonCloture = '';

    public string $raisonAnnulation = '';

    public bool $obligationAcceptee = false;

    public string $recherche = '';

    /** @var array<int, string> motif de dispense, par PG */
    public array $motifs = [];

    public ?string $erreur = null;

    public function mount(Sondage $sondage, Sondages $sondages): void
    {
        abort_unless($sondages->estGestionnaire($sondage, Auth::user()), 403);
        $this->sondage = $sondage;
    }

    public function publier(Sondages $sondages): void
    {
        $this->agir(function () use ($sondages) {
            $sondages->publier($this->sondage, Auth::user(), $this->obligationAcceptee);
            session()->flash('message', 'Sondage publié : les PG visés le voient dans leur espace.');
        });
    }

    public function refuser(Sondages $sondages): void
    {
        $this->agir(function () use ($sondages) {
            $sondages->refuser($this->sondage, Auth::user(), $this->raisonRefus);
            $this->raisonRefus = '';
            session()->flash('message', 'Sondage refusé : le créateur voit ta raison sur son brouillon.');
        });
    }

    public function cloturer(Sondages $sondages): void
    {
        $this->agir(function () use ($sondages) {
            $sondages->cloturerPlusTot($this->sondage, Auth::user(), $this->raisonCloture);
            $this->raisonCloture = '';
            session()->flash('message', 'Sondage clôturé. Les résultats sont figés.');
        });
    }

    public function annuler(Sondages $sondages): void
    {
        $this->agir(function () use ($sondages) {
            $sondages->annuler($this->sondage, Auth::user(), $this->raisonAnnulation);
            $this->raisonAnnulation = '';
            session()->flash('message', 'Sondage annulé. Les votes restent dans l’historique.');
        });
    }

    public function reprendre(Sondages $sondages): void
    {
        $this->agir(fn () => $sondages->retirerLaProposition($this->sondage, Auth::user()));
    }

    public function dispenser(int $pgId, Sondages $sondages): void
    {
        $this->agir(function () use ($pgId, $sondages) {
            $sondages->dispenser($this->sondage, Pg::findOrFail($pgId), Auth::user(), $this->motifs[$pgId] ?? null);
            unset($this->motifs[$pgId]);
        });
    }

    public function retirerLaDispense(int $pgId, Sondages $sondages): void
    {
        $this->agir(fn () => $sondages->retirerLaDispense($this->sondage, Pg::findOrFail($pgId), Auth::user()));
    }

    private function agir(callable $action): void
    {
        $this->erreur = null;
        try {
            $action();
        } catch (SondageRefuse $e) {
            $this->erreur = $e->getMessage();
        }
        $this->sondage->refresh();
    }

    public function render(Sondages $sondages)
    {
        $pg = Auth::user();
        $s = $this->sondage->load('cibles');
        $suivi = $s->estPublie() || $s->statut === StatutSondage::Annule;

        return view('ecrans.sondages.examiner', [
            'choix' => $s->choix()->get(),
            'peutPublier' => $sondages->peutPublier($pg),
            'estCreateur' => $s->createur_pg_id === $pg->id,
            'peutResultats' => $sondages->peutVoirResultats($s, $pg),
            'participation' => $suivi ? $sondages->participation($s) : null,
            'dispenses' => $suivi && $s->obligatoire ? $s->dispenses()->with('pg')->get() : collect(),
            'nonVotants' => $s->estPublie() && $s->obligatoire && $sondages->peutPublier($pg) ? $sondages->nonVotants($s, $this->recherche) : collect(),
            'cibles' => $this->descriptionDuPublic($s),
        ]);
    }

    /** « Tout le monde » ou « promo 225, groupe Gala, rôle bb ». */
    private function descriptionDuPublic(Sondage $s): string
    {
        if ($s->tous_les_pg) {
            return 'Tout le monde';
        }

        $noms = [];
        foreach ($s->cibles as $cible) {
            $noms[] = match ($cible->type->value) {
                'promo' => 'promo '.$cible->valeur,
                'groupe' => 'groupe '.(Groupe::find($cible->valeur)?->nom ?? '?'),
                default => 'rôle '.(Role::find($cible->valeur)?->nom ?? '?'),
            };
        }

        return implode(', ', $noms) ?: 'Personne (aucune cible choisie)';
    }
}
