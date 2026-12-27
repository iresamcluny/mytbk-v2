<?php

namespace App\Livewire\Repro;

use App\Domaines\Argent\Montant;
use App\Domaines\Droits\Permission;
use App\Domaines\Repro\Repro;
use App\Domaines\Repro\ReproRefuse;
use App\Livewire\Service\BarDuModeService;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * La grille de prix du Repro du bar (mode service, permission « gérer les
 * consos »). Toute la logique est dans App\Domaines\Repro\Repro.
 */
#[Title('Prix du Repro')]
class GrilleDePrix extends Component
{
    use BarDuModeService;

    /** @var array<string, string> prix saisis, par clé de la grille */
    public array $prix = [];

    public function mount(Repro $repro): void
    {
        $bar = $this->bar();
        foreach ($repro->grille($bar) as $cle => $centimes) {
            $this->prix[$cle] = $centimes > 0 ? number_format($centimes / 100, 2, ',', '') : '';
        }
    }

    private function bar()
    {
        $bar = $this->barAutorise(Permission::GererProduits);
        abort_unless($bar->repro, 403, 'Ton pian’s ne vend pas de Repro.');

        return $bar;
    }

    public function enregistrer(Repro $repro): void
    {
        $bar = $this->bar();
        $this->resetErrorBag();
        $valeurs = [];

        // On lit tout avant d'enregistrer : une faute de frappe ne laisse pas une grille à moitié changée.
        foreach (array_keys($repro->lignes()) as $cle) {
            $texte = trim($this->prix[$cle] ?? '');
            $centimes = $texte === '' ? 0 : Montant::lire($texte);
            if ($centimes === null) {
                $this->addError('prix.'.$cle, 'Prix illisible. Exemple : 0,10');

                return;
            }
            $valeurs[$cle] = $centimes;
        }

        try {
            foreach ($valeurs as $cle => $centimes) {
                $repro->fixerPrix($bar, auth()->user(), $cle, $centimes);
            }
        } catch (ReproRefuse $e) {
            $this->addError('prix', $e->getMessage());

            return;
        }

        $this->dispatch('enregistre');
        session()->flash('message', 'Grille du Repro enregistrée.');
    }

    public function render(Repro $repro)
    {
        return view('ecrans.repro.grille-de-prix', [
            'bar' => $this->bar(),
            'formats' => Repro::FORMATS,
            'couleurs' => Repro::COULEURS,
            'faces' => Repro::FACES,
            'options' => Repro::OPTIONS,
        ]);
    }
}
