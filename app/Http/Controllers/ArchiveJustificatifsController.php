<?php

namespace App\Http\Controllers;

use App\Domaines\Droits\Permission;
use App\Domaines\Historique\Historique;
use App\Domaines\Justificatifs\Justificatifs;
use App\Livewire\Harpags\RoleHarpagsDuModeService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * L'archive ZIP des pièces d'une période. Une page à part : renvoyée par un
 * écran Livewire, l'archive entière (des centaines de photos) tiendrait en mémoire.
 */
class ArchiveJustificatifsController extends Controller
{
    use RoleHarpagsDuModeService;

    public function __invoke(Request $requete, Justificatifs $justificatifs): BinaryFileResponse
    {
        $role = $this->roleAutorise(Permission::VerifierJustificatifs);
        $choix = $requete->validate([
            'debut' => 'required|date_format:Y-m-d',
            'fin' => 'required|date_format:Y-m-d|after_or_equal:debut',
            'bar' => 'nullable|integer',
        ]);
        $bar = isset($choix['bar']) ? (int) $choix['bar'] : null;

        set_time_limit(0);
        $archive = $justificatifs->archive($role->entite, Carbon::parse($choix['debut']), Carbon::parse($choix['fin']), $bar);
        abort_if($archive === null, 404, 'Aucune pièce (photo ou PDF) sur cette période.');
        Historique::noter('justificatifs.export_archive', $role, ['entite' => $role->entite->value, 'debut' => $choix['debut'], 'fin' => $choix['fin'], 'bar' => $bar]);

        return response()->download($archive, 'justificatifs-'.mb_strtolower($role->entite->libelle()).'-'.$choix['debut'].'-'.$choix['fin'].'.zip')->deleteFileAfterSend();
    }
}
