<?php

namespace App\Livewire\Usage;

use App\Domaines\Amphis\Horloge;
use App\Domaines\Usage\Usage;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Admin : ce qui est utilisé sur le site (pages ouvertes, clics, choix de
 * « Mon accueil »), les plus et les moins utilisés. Anonyme : voir
 * App\Domaines\Usage\Usage. Droit : reglages-avances.
 */
#[Title('Usage du site')]
class EcranUsage extends Component
{
    /** Nombre de jours regardés, jusqu'à aujourd'hui. */
    public int $jours = 30;

    public function mount(): void
    {
        abort_unless(Auth::user()?->can('reglages-avances'), 403);
    }

    public function render(Usage $usage)
    {
        $jours = in_array($this->jours, [7, 30, 90, 365], true) ? $this->jours : 30;
        $fin = Horloge::aujourdhui();
        $debut = Horloge::local(now())->subDays($jours - 1)->format('Y-m-d');

        return view('ecrans.usage.ecran-usage', [
            'pages' => $usage->classement(Usage::PAGE, $debut, $fin),
            'clics' => $usage->classement(Usage::CLIC, $debut, $fin),
            'choix' => $usage->classement(Usage::CHOIX, $debut, $fin),
            'semaines' => $usage->parSemaine(Usage::PAGE, $debut, $fin),
        ]);
    }
}
