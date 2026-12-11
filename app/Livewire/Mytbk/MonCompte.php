<?php

namespace App\Livewire\Mytbk;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\GestionComptes;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Annuaire\SansAlcool;
use App\Domaines\Annuaire\SansAlcoolRefuse;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Reglages\Reglages;
use App\Livewire\SansAlcool\ChoisitUnePersonneDeConfiance;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Mon compte : infos, mode absence (compte 1 et compte 2, séparément),
 * se mettre « sans alcool » (§ 2.6), se bloquer (§ 2.5).
 *
 * Le mode absence se met et s'enlève par le PG lui-même. « Sans alcool » et
 * le blocage (ZK) sont à sens unique : pour revenir en arrière, on passe par
 * un admin iresam. Pour « sans alcool », le PG choisit une durée et peut
 * désigner une personne de confiance, qui le lève (et qui voit ici ceux
 * qui l'ont désignée).
 */
#[Title('Mon compte')]
class MonCompte extends Component
{
    use ChoisitUnePersonneDeConfiance;

    public int $dureeJours = 0;

    public ?string $erreurSansAlcool = null;

    public function mount(): void
    {
        $this->dureeJours = (int) Reglages::valeur('sans_alcool.duree_min_jours');
    }

    public function changerModeAbsence(int $entite, bool $actif, GestionComptes $comptes): void
    {
        $entite = Entite::from($entite);
        $comptes->changerModeAbsence(Auth::user(), $entite, $actif);

        session()->flash('message', $actif
            ? "Mode absence activé : plus aucun débit sur ton compte {$entite->libelle()}."
            : "Mode absence désactivé : ton compte {$entite->libelle()} peut de nouveau être débité.");
    }

    public function passerSansAlcool(SansAlcool $sansAlcool): void
    {
        $this->erreurSansAlcool = null;

        try {
            $sansAlcool->passerSoiMeme(Auth::user(), $this->dureeJours, $this->confiance());
        } catch (SansAlcoolRefuse $e) {
            $this->erreurSansAlcool = $e->getMessage();

            return;
        }

        $this->retirerConfiance();
        session()->flash('message', "Ton compte est « sans alcool » pour {$this->dureeJours} jours.");
    }

    /** La personne de confiance lève le « sans alcool » de quelqu'un qui l'a désignée. */
    public function leverPour(int $pgId, SansAlcool $sansAlcool): void
    {
        try {
            $sansAlcool->lever(Pg::findOrFail($pgId), Auth::user());
        } catch (SansAlcoolRefuse $e) {
            $this->erreurSansAlcool = $e->getMessage();

            return;
        }

        session()->flash('message', 'Le « sans alcool » est levé.');
    }

    public function seBloquer(GestionComptes $comptes): void
    {
        $comptes->seBloquer(Auth::user());
        session()->flash('message', 'Ton compte est bloqué. Pour le débloquer, contacte l’I-Resam.');
    }

    public function render(Journal $journal, SansAlcool $sansAlcool)
    {
        $pg = Auth::user()->fresh();

        $absences = [];
        foreach (Entite::cases() as $entite) {
            if ($journal->aUnCompte($entite, $pg->id)) {
                $absences[] = ['entite' => $entite, 'actif' => $journal->enModeAbsence($entite, $pg->id)];
            }
        }

        return view('ecrans.mytbk.mon-compte', [
            'pg' => $pg,
            'bloque' => $pg->etat === EtatCompte::Bloque,
            'absences' => $absences,
            'confiance' => $this->confiance(),
            'resultatsConfiance' => $this->resultatsConfiance($pg->id),
            'proteges' => $sansAlcool->proteges($pg),
            'duree' => ['min' => Reglages::valeur('sans_alcool.duree_min_jours'), 'max' => Reglages::valeur('sans_alcool.duree_max_jours')],
        ]);
    }
}
