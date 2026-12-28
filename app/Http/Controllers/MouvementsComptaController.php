<?php

namespace App\Http\Controllers;

use App\Domaines\Droits\Permission;
use App\Domaines\Harpags\ExportsCompta;
use App\Domaines\Historique\Historique;
use App\Livewire\Harpags\RoleHarpagsDuModeService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Le détail des mouvements pour la compta, envoyé au fil de la lecture. Une
 * page à part : renvoyé par un écran Livewire, le fichier entier tiendrait en
 * mémoire, et une année de ventes n'y passe pas.
 */
class MouvementsComptaController extends Controller
{
    use RoleHarpagsDuModeService;

    public function __invoke(Request $requete, ExportsCompta $exports): StreamedResponse
    {
        $role = $this->roleAutorise(Permission::ExporterCompta);
        $choix = $requete->validate([
            'debut' => 'required|date_format:Y-m-d',
            'fin' => 'required|date_format:Y-m-d|after_or_equal:debut',
            'source' => ['required', Rule::in(ExportsCompta::SOURCES)],
            'service' => 'nullable|integer',
        ]);
        $service = isset($choix['service']) ? (int) $choix['service'] : null;
        Historique::noter('harpags.export_mouvements', $role, ['entite' => $role->entite->value, 'debut' => $choix['debut'], 'fin' => $choix['fin'], 'service' => $service, 'source' => $choix['source']]);

        return response()->streamDownload(
            function () use ($exports, $role, $choix, $service) {
                set_time_limit(0);
                $exports->ecrireMouvementsCsv($role->entite, Carbon::parse($choix['debut']), Carbon::parse($choix['fin']), $service, function (string $morceau) {
                    echo $morceau;
                }, $choix['source']);
            },
            'mouvements-compta-'.mb_strtolower($role->entite->libelle()).'-'.$choix['debut'].'-'.$choix['fin'].'.csv',
            ['Content-Type' => 'text/csv; charset=UTF-8'],
        );
    }
}
