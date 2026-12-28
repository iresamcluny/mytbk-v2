<?php

namespace App\Http\Controllers;

use App\Domaines\CarteBleue\CarteBleue;
use App\Domaines\Droits\Permission;
use App\Domaines\Historique\Historique;
use App\Livewire\CarteBleue\RoleCarteBleue;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * L'archive ZIP des pièces de la carte bleue. Une page à part, comme celle des
 * justificatifs : elle ne passe pas en mémoire.
 */
class ArchiveCarteBleueController extends Controller
{
    use RoleCarteBleue;

    public function __invoke(Request $requete, CarteBleue $carte): BinaryFileResponse
    {
        $role = $this->roleCb(Permission::GererCarteBleue);
        $choix = $requete->validate([
            'debut' => 'required|date_format:Y-m-d',
            'fin' => 'required|date_format:Y-m-d|after_or_equal:debut',
        ]);

        set_time_limit(0);
        $archive = $carte->archive(Carbon::parse($choix['debut']), Carbon::parse($choix['fin']));
        abort_if($archive === null, 404, 'Aucune pièce (photo ou PDF) sur cette période.');
        Historique::noter('carte_bleue.export_archive', $role, ['debut' => $choix['debut'], 'fin' => $choix['fin']]);

        return response()->download($archive, "carte-bleue-pieces-{$choix['debut']}-{$choix['fin']}.zip")->deleteFileAfterSend();
    }
}
