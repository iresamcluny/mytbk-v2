<?php

namespace App\Livewire\Mytbk;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\GestionComptes;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Mon compte : infos, mode absence (compte 1 et compte 2, séparément),
 * se mettre « sans alcool » (§ 2.6), se bloquer (§ 2.5).
 *
 * Le mode absence se met et s'enlève par le PG lui-même. « Sans alcool » et
 * le blocage (ZK) sont à sens unique : pour revenir en arrière, on passe par
 * un admin iresam.
 */
#[Title('Mon compte')]
class MonCompte extends Component
{
    public function changerModeAbsence(int $entite, bool $actif, GestionComptes $comptes): void
    {
        $entite = Entite::from($entite);
        $comptes->changerModeAbsence(Auth::user(), $entite, $actif);

        session()->flash('message', $actif
            ? "Mode absence activé : plus aucun débit sur ton compte {$entite->libelle()}."
            : "Mode absence désactivé : ton compte {$entite->libelle()} peut de nouveau être débité.");
    }

    public function passerSansAlcool(GestionComptes $comptes): void
    {
        $comptes->passerSansAlcoolSoiMeme(Auth::user());
        session()->flash('message', 'Ton compte est maintenant « sans alcool ».');
    }

    public function seBloquer(GestionComptes $comptes): void
    {
        $comptes->seBloquer(Auth::user());
        session()->flash('message', 'Ton compte est bloqué. Pour le débloquer, contacte l’I-Resam.');
    }

    public function render(Journal $journal)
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
        ]);
    }
}
