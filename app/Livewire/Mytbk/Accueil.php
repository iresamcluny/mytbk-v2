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
    /** Comptes dont le PG a demandé « Afficher plus » (5 mouvements par défaut, 15 au plus). */
    public array $deplies = [];

    public function afficherPlus(string $entite): void
    {
        if (Entite::tryFrom($entite) !== null && ! in_array($entite, array_map('strval', $this->deplies), true)) {
            $this->deplies[] = $entite;
        }
    }

    public function render(Journal $journal, TotalConsomme $totalConsomme, CalendrierExances $exances)
    {
        $pg = Auth::user();

        // Les deux comptes sont toujours affichés, même celui que le PG n'a
        // pas encore : sinon on croit à un oubli.
        $comptes = [];
        foreach (Entite::cases() as $entite) {
            $solde = $journal->solde($entite, $pg->id);
            $comptes[] = [
                'entite' => $entite,
                'solde' => $solde,
                'consomme' => $solde === null ? null : $totalConsomme->duPg($entite, $pg->id),
                'absence' => $solde !== null && $journal->enModeAbsence($entite, $pg->id),
                'deplie' => in_array((string) $entite->value, $this->deplies, true),
                'derniers' => $solde === null ? collect() : Mouvement::de($entite)->where('pg_id', $pg->id)->latest('id')->limit(15)->get(),
            ];
        }

        return view('ecrans.mytbk.accueil', [
            'pg' => $pg,
            'comptes' => $comptes,
            'exances' => $exances->duJour(),
            'roles' => $pg->rolesPourModeService(),
            'aLaCarte' => app(CarteBleue::class)->detient($pg),
            'retourAttendu' => app(CarteBleue::class)->retourEnAttente($pg),
        ]);
    }
}
