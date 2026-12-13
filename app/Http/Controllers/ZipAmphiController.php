<?php

namespace App\Http\Controllers;

use App\Domaines\Amphis\DepotsPdf;
use App\Domaines\Amphis\DroitsAmphis;
use App\Domaines\Amphis\Horloge;
use App\Domaines\Amphis\PlageAmphi;
use App\Domaines\Historique\Historique;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Tous les PDF d'une plage dans un seul zip, pour le gestionnaire de l'amphi. */
class ZipAmphiController extends Controller
{
    public function __invoke(PlageAmphi $plage, DroitsAmphis $droits, DepotsPdf $pdf): BinaryFileResponse
    {
        abort_unless($droits->peutGerer(Auth::user(), $plage->amphi), 403);

        $fichier = $pdf->zip($plage);
        abort_if($fichier === null, 404, 'Aucun PDF n’a été déposé pour cette plage.');

        Historique::noter('amphi.zip_telecharge', $plage, [], Auth::id());

        $nom = 'pdf-'.Str::slug($plage->amphi->nom).'-'.Horloge::local($plage->debut)->format('Y-m-d-Hi').'.zip';

        return response()->download($fichier, $nom, ['X-Content-Type-Options' => 'nosniff'])->deleteFileAfterSend(true);
    }
}
