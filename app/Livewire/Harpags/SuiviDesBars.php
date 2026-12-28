<?php

namespace App\Livewire\Harpags;

use App\Domaines\Amphis\Horloge;
use App\Domaines\Droits\Permission;
use App\Domaines\Harpags\SuiviDesBars as Suivi;
use App\Domaines\Historique\Historique;
use App\Domaines\Micromarche\EcartsInventaire;
use App\Domaines\Micromarche\Micromarche;
use App\Domaines\Pians\Pians;
use App\Domaines\Reglages\Modules;
use App\Domaines\Reglages\Reglages;
use App\Domaines\Stats\StatsDuBar;
use App\Domaines\Stock\Futs;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * L'espace des harpag's : les ventes, les stocks et l'encours de tous les
 * bars de leur entité, le suivi du micromarché, et les exports. Lecture seule.
 * Logique : App\Domaines\Harpags\SuiviDesBars.
 */
#[Title('Suivi des bars')]
class SuiviDesBars extends Component
{
    use RoleHarpagsDuModeService;

    private const ONGLETS = ['ensemble', 'ventes', 'stocks', 'micromarche'];

    /** Ce qui s'exporte : le nom du fichier, et s'il dépend de la période. */
    private const EXPORTS = ['bars' => true, 'ventes' => true, 'stocks' => false, 'situation' => false];

    #[Url]
    public string $onglet = 'ensemble';

    /** Le bar choisi, ou vide pour tous. */
    #[Url(as: 'bar')]
    public string $barId = '';

    public string $debut = '';

    public string $fin = '';

    public function mount(): void
    {
        $this->roleAutorise(Permission::SuivreLesBars);
        $this->debut = Horloge::local(now())->subDays(29)->toDateString();
        $this->fin = Horloge::aujourdhui();
    }

    public function ouvrir(string $onglet): void
    {
        $this->onglet = $onglet;
    }

    /** Depuis la vue d'ensemble : le détail des ventes d'un bar. */
    public function voirLeBar(int $id): void
    {
        $this->barId = (string) $id;
        $this->onglet = 'ventes';
    }

    /**
     * Le bar choisi, cherché parmi ceux de l'entité du rôle : on n'ouvre
     * jamais un bar de l'autre entité en changeant l'adresse.
     *
     * @param  Collection<int, Pians>  $bars
     */
    private function bar(Collection $bars): ?Pians
    {
        return $this->barId === '' ? null : $bars->firstWhere('id', (int) $this->barId);
    }

    private function periodeValide(): bool
    {
        return strtotime($this->debut) && strtotime($this->fin) && $this->debut <= $this->fin;
    }

    public function exporter(string $quoi, Suivi $suivi): ?StreamedResponse
    {
        $role = $this->roleAutorise(Permission::SuivreLesBars);
        abort_unless(array_key_exists($quoi, self::EXPORTS), 404);
        $avecPeriode = self::EXPORTS[$quoi];
        if ($avecPeriode && ! $this->periodeValide()) {
            return null;
        }

        // Le total par bar et la situation du jour concernent toujours toute l'entité.
        $bar = in_array($quoi, ['ventes', 'stocks'], true) ? $this->bar($suivi->bars($role->entite)) : null;
        $csv = match ($quoi) {
            'bars' => $suivi->csvParBar($role->entite, $this->debut, $this->fin),
            'ventes' => $suivi->csvVentes($role->entite, $this->debut, $this->fin, $bar),
            'stocks' => $suivi->csvStocks($role->entite, $bar),
            'situation' => $suivi->csvSituation($role->entite),
        };
        Historique::noter('harpags.export_suivi', $role, array_filter([
            'quoi' => $quoi,
            'entite' => $role->entite->value,
            'bar' => $bar?->nom,
            'debut' => $avecPeriode ? $this->debut : null,
            'fin' => $avecPeriode ? $this->fin : null,
        ]), Auth::id());

        $nom = $quoi.'-'.str($bar->nom ?? $role->entite->libelle())->slug().'-'.($avecPeriode ? $this->debut.'-'.$this->fin : Horloge::aujourdhui()).'.csv';

        return response()->streamDownload(fn () => print ($csv), $nom, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function render(Suivi $suivi, StatsDuBar $stats, Futs $futs, Micromarche $micromarche, EcartsInventaire $ecarts)
    {
        $entite = $this->roleAutorise(Permission::SuivreLesBars)->entite;
        $bars = $suivi->bars($entite);
        $bar = $this->bar($bars);
        $libreService = Modules::actif(Modules::MICROMARCHE) ? $bars->first(fn (Pians $p) => $p->libre_service && $p->actif) : null;

        $onglet = in_array($this->onglet, self::ONGLETS, true) && ($this->onglet !== 'micromarche' || $libreService) ? $this->onglet : 'ensemble';
        $periodeValide = $this->periodeValide();

        // Chaque onglet ne lit que ce qu'il montre.
        $donnees = match (true) {
            $onglet === 'stocks' => ['stocks' => $suivi->stocks($entite, $bar)->groupBy(fn (array $l) => $l['bar']->id)],
            $onglet === 'micromarche' => [
                'ventes' => $micromarche->ventesRecentes($libreService),
                'releves' => $ecarts->releves($libreService),
                'seuil' => (int) Reglages::valeur('micromarche.ecart_alerte_pourcent'),
            ],
            $onglet === 'ensemble' => [
                'situation' => $suivi->situation($entite),
                'parBar' => $periodeValide ? $suivi->parBar($entite, $this->debut, $this->fin) : collect(),
            ],
            ! $periodeValide => [],
            $bar !== null => $this->detailDuBar($bar, $stats, $futs),
            default => ['ventesParBar' => $suivi->ventes($entite, $this->debut, $this->fin)->groupBy(fn (array $l) => $l['bar']->id)],
        };

        return view('ecrans.harpags.suivi-des-bars', $donnees + [
            'entite' => $entite,
            'bars' => $bars,
            'bar' => $bar,
            'ongletOuvert' => $onglet,
            'libreService' => $libreService,
            'periodeValide' => $periodeValide,
        ]);
    }

    /** Les mêmes stats que celles que le bar voit chez lui. */
    private function detailDuBar(Pians $bar, StatsDuBar $stats, Futs $futs): array
    {
        $resultat = $stats->pour($bar, $this->debut, $this->fin);

        return [
            'resultat' => $resultat,
            'futs' => $futs->stats($bar, Horloge::debutDuJour($this->debut), Horloge::finDuJour($this->fin)),
            'maxHeure' => max(1, max(array_column($resultat['heures'], 'quantite'))),
        ];
    }
}
