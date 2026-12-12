<?php

namespace App\Livewire\Mytbk;

use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Argent\TotalConsomme;
use App\Domaines\CarteBleue\CarteBleue;
use App\Domaines\Exances\CalendrierExances;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Accueil MyTBK côté PG (§ 7.2) : soldes, total consommé depuis la refonte,
 * derniers mouvements, calendrier des exances, et accès au mode service si le
 * PG a des rôles.
 */
#[Title('Accueil')]
class Accueil extends Component
{
    /** « tout », ou le numéro d'une entité (1 = Asso, 2 = MP) : filtre de la liste des mouvements. */
    public string $filtre = 'tout';

    /** « Afficher plus » : 5 mouvements par défaut, 15 au plus. */
    public bool $deplie = false;

    public function filtrer(string $filtre): void
    {
        $this->filtre = $filtre === 'tout' || Entite::tryFrom((int) $filtre) !== null ? $filtre : 'tout';
    }

    public function afficherPlus(): void
    {
        $this->deplie = true;
    }

    public function render(Journal $journal, TotalConsomme $totalConsomme, CalendrierExances $exances)
    {
        $pg = Auth::user();

        // Les deux comptes sont toujours affichés, même celui que le PG n'a
        // pas encore : sinon on croit à un oubli.
        $comptes = [];
        $mouvements = collect();
        foreach (Entite::cases() as $entite) {
            $solde = $journal->solde($entite, $pg->id);
            $comptes[] = [
                'entite' => $entite,
                'solde' => $solde,
                'consomme' => $solde === null ? null : $totalConsomme->duPg($entite, $pg->id),
                'absence' => $solde !== null && $journal->enModeAbsence($entite, $pg->id),
            ];
            if ($solde !== null && ($this->filtre === 'tout' || (int) $this->filtre === $entite->value)) {
                $mouvements = $mouvements->concat(Mouvement::de($entite)->where('pg_id', $pg->id)->with('pians')->latest('id')->limit(15)->get());
            }
        }
        // Les deux journaux mélangés, du plus récent au plus ancien.
        $mouvements = $mouvements->sortByDesc(fn (Mouvement $m) => $m->effectue_le->getTimestamp() * 1000000 + $m->id)->take(15)->values();

        return view('ecrans.mytbk.accueil', [
            'pg' => $pg,
            'comptes' => $comptes,
            'mouvements' => $mouvements,
            'exances' => $exances->duJour(),
            'roles' => $pg->rolesPourModeService(),
            'aLaCarte' => app(CarteBleue::class)->detient($pg),
            'retourAttendu' => app(CarteBleue::class)->retourEnAttente($pg),
        ]);
    }
}
