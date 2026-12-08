<?php

namespace App\Livewire\Mytbk;

use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\Mouvement;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Accueil MyTBK côté PG (§ 7.2) : soldes, derniers mouvements, et accès au
 * mode service si le PG a des rôles.
 */
#[Title('Accueil')]
class Accueil extends Component
{
    public function render(Journal $journal)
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
                'absence' => $solde !== null && $journal->enModeAbsence($entite, $pg->id),
                'derniers' => $solde === null ? collect() : Mouvement::de($entite)->where('pg_id', $pg->id)->latest('id')->limit(10)->get(),
            ];
        }

        return view('ecrans.mytbk.accueil', [
            'pg' => $pg,
            'comptes' => $comptes,
            'roles' => $pg->rolesPourModeService(),
        ]);
    }
}
