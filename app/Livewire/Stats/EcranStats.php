<?php

namespace App\Livewire\Stats;

use App\Domaines\Amphis\Horloge;
use App\Domaines\Droits\Permission;
use App\Domaines\Historique\Historique;
use App\Domaines\Stats\StatsDuBar;
use App\Domaines\Stock\Futs;
use App\Livewire\Service\BarDuModeService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Stats du bar en mode service : ventes par conso et par heure sur une
 * période, tops, export CSV. Logique : App\Domaines\Stats\StatsDuBar.
 */
#[Title('Stats')]
class EcranStats extends Component
{
    use BarDuModeService;

    public string $debut = '';

    public string $fin = '';

    /** 'quantite' ou 'litres' : le critère du classement. */
    public string $classement = 'quantite';

    public function mount(): void
    {
        $this->barAutorise(Permission::VoirStats);
        $this->debut = Horloge::local(now())->subDays(29)->toDateString();
        $this->fin = Horloge::aujourdhui();
    }

    public function exporter(StatsDuBar $stats): StreamedResponse
    {
        $bar = $this->barAutorise(Permission::VoirStats);
        $resultat = $stats->pour($bar, $this->debut, $this->fin);
        Historique::noter('stats.exportees', $bar, ['debut' => $this->debut, 'fin' => $this->fin], Auth::id());

        return response()->streamDownload(
            fn () => print ($stats->csv($resultat)),
            'stats-'.str($bar->nom)->slug().'-'.$this->debut.'-'.$this->fin.'.csv',
            ['Content-Type' => 'text/csv; charset=UTF-8'],
        );
    }

    public function render(StatsDuBar $stats, Futs $futs)
    {
        $bar = $this->barAutorise(Permission::VoirStats);
        $periodeValide = strtotime($this->debut) && strtotime($this->fin) && $this->debut <= $this->fin;
        $resultat = $periodeValide ? $stats->pour($bar, $this->debut, $this->fin) : null;

        if ($resultat && $this->classement === 'litres') {
            $resultat['produits'] = $resultat['produits']->sortByDesc('centilitres')->values();
        }

        return view('ecrans.stats.bar', [
            'bar' => $bar,
            'resultat' => $resultat,
            'periodeValide' => $periodeValide,
            'futs' => $periodeValide ? $futs->stats($bar, Horloge::debutDuJour($this->debut), Horloge::finDuJour($this->fin)) : collect(),
            'maxHeure' => $resultat ? max(1, max(array_column($resultat['heures'], 'quantite'))) : 1,
        ]);
    }
}
