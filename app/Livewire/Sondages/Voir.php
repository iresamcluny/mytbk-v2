<?php

namespace App\Livewire\Sondages;

use App\Domaines\Sondages\Sondage;
use App\Domaines\Sondages\SondageRefuse;
use App\Domaines\Sondages\Sondages;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Un sondage : voter (ou changer son vote s'il est public et modifiable) et,
 * quand c'est permis, voir les résultats. Les règles sont dans Sondages.
 */
#[Title('Sondage')]
class Voir extends Component
{
    public Sondage $sondage;

    /** Le choix d'un sondage à réponse unique (la valeur d'un bouton radio est un texte). */
    public ?string $unique = null;

    /** Les choix d'un sondage à réponses multiples. */
    public array $multiple = [];

    /** La réponse écrite (texte, nombre, date). */
    public string $texte = '';

    /** Ce qu'on précise à « Autre ». */
    public string $autre = '';

    public ?string $erreur = null;

    public function mount(Sondage $sondage, Sondages $sondages): void
    {
        abort_unless($sondages->peutVoir($sondage, Auth::user()), 403);
        $this->sondage = $sondage;
        $this->preremplir($sondages);
    }

    /** Un vote public déjà fait revient dans le formulaire, pour pouvoir le changer. */
    private function preremplir(Sondages $sondages): void
    {
        $mes = $sondages->sesChoix($this->sondage, Auth::user());
        $this->unique = $mes === [] || $this->sondage->choix_multiple ? null : (string) $mes[0];
        $this->multiple = $this->sondage->choix_multiple ? array_map('strval', $mes) : [];

        $ecrit = (string) $sondages->sonTexte($this->sondage, Auth::user());
        $this->texte = $this->sondage->format->libre() ? $ecrit : '';
        $this->autre = $this->sondage->format->libre() ? '' : $ecrit;
        if ($this->autre !== '' && ! $this->sondage->choix_multiple) {
            $this->unique = 'autre';
        }
    }

    public function voter(Sondages $sondages): void
    {
        $this->erreur = null;
        $ids = $this->sondage->choix_multiple ? $this->multiple : array_filter([$this->unique], fn ($v) => $v !== null && $v !== '' && $v !== 'autre');
        $texte = match (true) {
            $this->sondage->format->libre() => $this->texte,
            // Réponse unique : le texte de « Autre » ne compte que si « Autre » est coché.
            ! $this->sondage->choix_multiple && $this->unique !== 'autre' => '',
            default => $this->autre,
        };
        if (! $this->sondage->choix_multiple && $this->unique === 'autre' && trim($this->autre) === '') {
            $this->erreur = 'Précise ta réponse « Autre ».';

            return;
        }

        try {
            $sondages->voter($this->sondage, Auth::user(), array_values($ids), $texte);
            session()->flash('message', $this->sondage->estOuvert() ? 'Ton vote est enregistré.' : 'Ton vote est enregistré : tu es débloqué. Il ne compte pas dans les résultats, car le sondage est clos.');
        } catch (SondageRefuse $e) {
            $this->erreur = $e->getMessage();
        }
        $this->sondage->refresh();
    }

    public function render(Sondages $sondages)
    {
        $pg = Auth::user();
        $this->sondage->load('cibles');
        $peutResultats = $sondages->peutVoirResultats($this->sondage, $pg);

        return view('ecrans.sondages.voir', [
            'choix' => $this->sondage->choix()->get(),
            'estVise' => $sondages->estVise($this->sondage, $pg),
            'aVote' => $sondages->aVote($this->sondage, $pg),
            'gestionnaire' => $sondages->estGestionnaire($this->sondage, $pg),
            'peutResultats' => $peutResultats,
            'resultats' => $peutResultats ? $sondages->resultats($this->sondage) : null,
            'nominatifs' => $peutResultats ? $sondages->votesNominatifs($this->sondage) : [],
        ]);
    }
}
