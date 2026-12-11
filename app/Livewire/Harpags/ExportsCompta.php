<?php

namespace App\Livewire\Harpags;

use App\Domaines\Droits\Permission;
use App\Domaines\Harpags\ExportsCompta as Exports;
use App\Domaines\Historique\Historique;
use App\Domaines\Pians\Pians;
use Carbon\Carbon;
use Livewire\Attributes\Title;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Exports pour la compta d'un harpag's : détail des mouvements et bilan par
 * service, sur une période (§ 3.5). Logique : App\Domaines\Harpags\ExportsCompta.
 */
#[Title('Exports compta')]
class ExportsCompta extends Component
{
    use RoleHarpagsDuModeService;

    public string $debut = '';

    public string $fin = '';

    public string $serviceId = '';

    public ?string $erreur = null;

    public function mount(): void
    {
        $this->roleAutorise(Permission::ExporterCompta);
        $this->debut = now()->startOfMonth()->toDateString();
        $this->fin = now()->toDateString();
    }

    /** @return array{0: Carbon, 1: Carbon}|null */
    private function periode(): ?array
    {
        try {
            $debut = Carbon::createFromFormat('Y-m-d', $this->debut)->startOfDay();
            $fin = Carbon::createFromFormat('Y-m-d', $this->fin)->endOfDay();
        } catch (\Throwable) {
            $this->erreur = 'Choisis deux dates valides.';

            return null;
        }
        if ($fin->lt($debut)) {
            $this->erreur = 'La fin est avant le début.';

            return null;
        }
        $this->erreur = null;

        return [$debut, $fin];
    }

    public function exporterMouvements(Exports $exports): ?StreamedResponse
    {
        $role = $this->roleAutorise(Permission::ExporterCompta);
        if (! ($periode = $this->periode())) {
            return null;
        }
        [$debut, $fin] = $periode;
        $service = $this->serviceId !== '' ? (int) $this->serviceId : null;
        Historique::noter('harpags.export_mouvements', $role, ['entite' => $role->entite->value, 'debut' => $this->debut, 'fin' => $this->fin, 'service' => $service]);

        return response()->streamDownload(
            fn () => $exports->ecrireMouvementsCsv($role->entite, $debut, $fin, $service, function (string $morceau) {
                echo $morceau;
            }),
            'mouvements-harpags-'.mb_strtolower($role->entite->libelle()).'-'.$debut->format('Y-m-d').'-'.$fin->format('Y-m-d').'.csv',
            ['Content-Type' => 'text/csv; charset=UTF-8'],
        );
    }

    public function exporterBilan(Exports $exports): ?StreamedResponse
    {
        $role = $this->roleAutorise(Permission::ExporterCompta);
        if (! ($periode = $this->periode())) {
            return null;
        }
        [$debut, $fin] = $periode;
        $service = $this->serviceId !== '' ? (int) $this->serviceId : null;
        Historique::noter('harpags.export_bilan', $role, ['entite' => $role->entite->value, 'debut' => $this->debut, 'fin' => $this->fin, 'service' => $service]);

        return response()->streamDownload(
            fn () => print ($exports->bilanCsv($role->entite, $debut, $fin, $service)),
            'bilan-harpags-'.mb_strtolower($role->entite->libelle()).'-'.$debut->format('Y-m-d').'-'.$fin->format('Y-m-d').'.csv',
            ['Content-Type' => 'text/csv; charset=UTF-8'],
        );
    }

    public function render(Exports $exports)
    {
        $role = $this->roleAutorise(Permission::ExporterCompta);
        $periode = $this->periode();
        $service = $this->serviceId !== '' ? (int) $this->serviceId : null;

        return view('ecrans.harpags.exports-compta', [
            'role' => $role,
            'services' => Pians::where('entite', $role->entite->value)->orderBy('nom')->get(),
            'bilan' => $periode ? $exports->bilanParService($role->entite, $periode[0], $periode[1], $service) : collect(),
        ]);
    }
}
