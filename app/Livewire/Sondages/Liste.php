<?php

namespace App\Livewire\Sondages;

use App\Domaines\Sondages\ParticipationSondage;
use App\Domaines\Sondages\Sondages;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Les sondages d'un PG (§ 5 quater) : ceux auxquels il doit répondre, ceux en
 * cours où il a voté, et les sondages terminés.
 */
#[Title('Sondages')]
class Liste extends Component
{
    public function render(Sondages $sondages)
    {
        $pg = Auth::user();
        $visibles = $sondages->pourLePg($pg);
        $aVote = ParticipationSondage::query()->where('pg_id', $pg->id)->pluck('sondage_id')->all();

        // Un sondage obligatoire (clos, ou presque) auquel il n'a pas voté : il bloque sa conso tant qu'il n'a pas voté.
        $bloquant = $sondages->bloquantPour($pg);

        return view('ecrans.sondages.liste', [
            // Celui qui bloque se vote encore après sa clôture : il est en tête, pas dans « Terminés ».
            'aVoter' => $visibles->filter(fn ($s) => ($s->estOuvert() && ! in_array($s->id, $aVote, true)) || $s->is($bloquant))->sortBy('cloture_le')->values(),
            'enCours' => $visibles->filter(fn ($s) => $s->estOuvert() && in_array($s->id, $aVote, true))->values(),
            'termines' => $visibles->filter(fn ($s) => $s->estClos() && ! $s->is($bloquant))->take(30)->values(),
            'bloquant' => $bloquant,
            'aVote' => $aVote,
            'peutGerer' => Gate::allows('gerer-sondages'),
        ]);
    }
}
