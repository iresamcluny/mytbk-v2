<?php

namespace App\Livewire\Harpags;

use App\Domaines\Amphis\Horloge;
use App\Domaines\Droits\Permission;
use App\Domaines\Harpags\Negatss as ListeNegatss;
use App\Domaines\Historique\Historique;
use Livewire\Attributes\Title;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Les negat'ss de l'entité de la série harpag's : recherche, filtres
 * prom's / tabagn's, tri, export CSV (§ 4). Lecture seule.
 */
#[Title('Negat’ss')]
class Negatss extends Component
{
    use RoleHarpagsDuModeService;

    public string $recherche = '';

    public string $promo = '';

    public string $tbk = '';

    public string $tri = 'solde';

    public function mount(): void
    {
        $this->roleAutorise(Permission::VoirNegatss);
    }

    public function exporter(ListeNegatss $negatss): StreamedResponse
    {
        $role = $this->roleAutorise(Permission::VoirNegatss);
        $lignes = $negatss->liste($role->entite, $this->recherche, $this->promo, $this->tbk, $this->tri);
        Historique::noter('harpags.negatss_exportes', $role, ['entite' => $role->entite->value, 'lignes' => $lignes->count()]);

        $nom = 'negatss-'.mb_strtolower($role->entite->libelle()).'-'.Horloge::aujourdhui().'.csv';

        return response()->streamDownload(fn () => print ($negatss->exporterCsv($lignes, $role->entite)), $nom, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function render(ListeNegatss $negatss)
    {
        $role = $this->roleAutorise(Permission::VoirNegatss);
        $tri = array_key_exists($this->tri, ListeNegatss::TRIS) ? $this->tri : 'solde';
        $lignes = $negatss->liste($role->entite, $this->recherche, $this->promo, $this->tbk, $tri);

        return view('ecrans.harpags.negatss', [
            'role' => $role,
            'lignes' => $lignes,
            'total' => $negatss->total($lignes),
            'filtres' => $negatss->filtres($role->entite),
            'tris' => ListeNegatss::TRIS,
        ]);
    }
}
