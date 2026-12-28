<?php

namespace App\Livewire\Sondages;

use App\Domaines\Ciblage\Ciblage;
use App\Domaines\Sondages\Sondage;
use App\Domaines\Sondages\SondageRefuse;
use App\Domaines\Sondages\Sondages;
use App\Domaines\Sondages\StatutSondage;
use App\Livewire\Ciblage\ChoisitDesCibles;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Écrire un sondage (ou corriger un brouillon, ou un sondage refusé) et le
 * proposer à ceux qui publient. Seul le créateur y accède, avant la validation.
 */
#[Title('Écrire un sondage')]
class Editer extends Component
{
    use ChoisitDesCibles;

    public ?Sondage $sondage = null;

    public string $titre = '';

    public string $description = '';

    /** @var list<string> */
    public array $choix = ['', ''];

    /** « unique », « multiple », « texte », « paragraphe », « nombre » ou « date ». */
    public string $reponse = 'unique';

    public bool $autre_possible = false;

    public bool $facultatif = false;

    public bool $anonyme = false;

    public bool $resultats_en_direct = false;

    public bool $vote_modifiable = false;

    public bool $obligatoire = false;

    /** Date et heure de clôture saisies à l'heure de l'asso (datetime-local). */
    public string $cloture = '';

    public ?string $erreur = null;

    public function mount(?Sondage $sondage, Sondages $sondages): void
    {
        $pg = Auth::user();
        abort_unless($sondages->peutCreer($pg), 403);

        if ($sondage?->exists) {
            abort_unless($sondage->createur_pg_id === $pg->id && $sondage->statut->modifiable(), 403);
            $this->sondage = $sondage;
            $this->titre = $sondage->titre;
            $this->description = (string) $sondage->description;
            $this->choix = $sondage->choix()->pluck('libelle')->all();
            while (count($this->choix) < 2) {
                $this->choix[] = '';
            }
            $this->reponse = $sondage->format->libre() ? $sondage->format->value : ($sondage->choix_multiple ? 'multiple' : 'unique');
            $this->autre_possible = $sondage->autre_possible;
            $this->facultatif = $sondage->facultatif;
            $this->anonyme = $sondage->anonyme;
            $this->resultats_en_direct = $sondage->resultats_en_direct;
            $this->vote_modifiable = $sondage->vote_modifiable;
            $this->obligatoire = $sondage->obligatoire;
            $this->chargerLesCibles($sondage->tous_les_pg, $sondage->cibles()->get());
            $this->cloture = $sondage->clotureDansUnChamp();
        } else {
            // Par défaut : une semaine, à 23 h, heure de l'asso.
            $this->cloture = now()->timezone(Sondage::FUSEAU)->addDays(7)->setTime(23, 0)->format('Y-m-d\TH:i');
        }
    }

    public function ajouterChoix(): void
    {
        $this->choix[] = '';
    }

    public function retirerChoix(int $index): void
    {
        unset($this->choix[$index]);
        $this->choix = array_values($this->choix);
        while (count($this->choix) < 2) {
            $this->choix[] = '';
        }
    }

    /** Un vote anonyme ne se change pas : on décoche l'option. */
    public function updatedAnonyme(): void
    {
        if ($this->anonyme) {
            $this->vote_modifiable = false;
        }
    }

    /** @throws SondageRefuse */
    private function enregistrer(Sondages $sondages): Sondage
    {
        $this->sondage = $sondages->enregistrer(Auth::user(), $this->sondage, [
            'titre' => $this->titre,
            'description' => $this->description,
            'choix' => $this->choix,
            'format' => in_array($this->reponse, ['unique', 'multiple'], true) ? 'choix' : $this->reponse,
            'choix_multiple' => $this->reponse === 'multiple',
            'autre_possible' => $this->autre_possible,
            'facultatif' => $this->facultatif,
            'anonyme' => $this->anonyme,
            'resultats_en_direct' => $this->resultats_en_direct,
            'vote_modifiable' => $this->vote_modifiable,
            'obligatoire' => $this->obligatoire,
            'tous_les_pg' => $this->tousLesPg(),
            'cibles' => $this->ciblesSaisies(),
            'cloture_le' => Sondage::dateDepuisUnChamp($this->cloture),
        ]);

        return $this->sondage;
    }

    public function sauver(Sondages $sondages): void
    {
        $this->erreur = null;
        try {
            $this->enregistrer($sondages);
            session()->flash('message', 'Brouillon enregistré.');
            $this->dispatch('enregistre');
        } catch (SondageRefuse $e) {
            $this->erreur = $e->getMessage();
        }
    }

    public function proposer(Sondages $sondages): void
    {
        $this->erreur = null;
        try {
            $sondage = $this->enregistrer($sondages);
            $sondages->proposer($sondage, Auth::user());
        } catch (SondageRefuse $e) {
            $this->erreur = $e->getMessage();

            return;
        }

        session()->flash('message', 'Ton sondage est proposé : il part à ceux qui publient.');
        $this->redirectRoute('sondages.gestion', navigate: true);
    }

    public function render()
    {
        return view('ecrans.sondages.editer', [
            'refuse' => $this->sondage?->statut === StatutSondage::Refuse ? $this->sondage->motif_decision : null,
            'possibles' => app(Ciblage::class)->possibles(),
        ]);
    }
}
