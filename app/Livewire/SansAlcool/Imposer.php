<?php

namespace App\Livewire\SansAlcool;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Annuaire\RecherchePg;
use App\Domaines\Annuaire\SansAlcool;
use App\Domaines\Annuaire\SansAlcoolRefuse;
use App\Domaines\Reglages\Reglages;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Mettre quelqu'un en « sans alcool » sans qu'il puisse l'enlever lui-même
 * (permission « Mettre un PG en sans alcool »), et lever ceux qu'on a mis.
 */
#[Title('Sans alcool')]
class Imposer extends Component
{
    use ChoisitUnePersonneDeConfiance;

    public string $recherche = '';

    public ?int $cibleId = null;

    public int $dureeJours = 0;

    public ?string $erreur = null;

    public function mount(): void
    {
        Gate::authorize('imposer-sans-alcool');
        $this->dureeJours = (int) Reglages::valeur('sans_alcool.duree_min_jours');
    }

    public function choisirCible(int $id): void
    {
        $this->cibleId = $id;
        $this->recherche = '';
    }

    public function changerCible(): void
    {
        $this->cibleId = null;
    }

    public function imposer(SansAlcool $sansAlcool): void
    {
        Gate::authorize('imposer-sans-alcool');
        $this->erreur = null;
        $cible = $this->cibleId ? Pg::find($this->cibleId) : null;
        if (! $cible) {
            $this->erreur = 'Choisis d’abord la personne.';

            return;
        }

        try {
            $sansAlcool->imposer($cible, Auth::user(), $this->dureeJours, $this->confiance());
        } catch (SansAlcoolRefuse $e) {
            $this->erreur = $e->getMessage();

            return;
        }

        $this->cibleId = null;
        $this->retirerConfiance();
        session()->flash('message', "{$cible->nomAffiche()} est « sans alcool » pour {$this->dureeJours} jours.");
    }

    public function lever(int $pgId, SansAlcool $sansAlcool): void
    {
        Gate::authorize('imposer-sans-alcool');

        try {
            $sansAlcool->lever(Pg::findOrFail($pgId), Auth::user());
        } catch (SansAlcoolRefuse $e) {
            $this->erreur = $e->getMessage();

            return;
        }

        session()->flash('message', 'Le « sans alcool » est levé.');
    }

    public function render(SansAlcool $sansAlcool)
    {
        $cible = $this->cibleId ? Pg::find($this->cibleId) : null;
        $resultats = collect();
        if (! $cible && RecherchePg::assezLongue($this->recherche)) {
            $resultats = Pg::query()->where('etat', EtatCompte::Actif->value)->whereNull('anonymise_le')
                ->where('id', '!=', Auth::id())->recherche($this->recherche)->orderBy('buque')->limit(6)->get();
        }

        return view('ecrans.sans-alcool.imposer', [
            'cible' => $cible,
            'resultats' => $resultats,
            'confiance' => $this->confiance(),
            'resultatsConfiance' => $this->resultatsConfiance($this->cibleId),
            'imposes' => $sansAlcool->imposes(),
            'duree' => ['min' => Reglages::valeur('sans_alcool.duree_min_jours'), 'max' => Reglages::valeur('sans_alcool.duree_max_jours')],
        ]);
    }
}
