<?php

namespace App\Http\Controllers;

use App\Domaines\Historique\Historique;
use App\Domaines\Sondages\ExportSondage;
use App\Domaines\Sondages\Sondage;
use App\Domaines\Sondages\Sondages;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Export CSV d'un sondage : le créateur et ceux qui publient, une fois que
 * les résultats sont visibles (à la clôture, ou en direct). Avec ?detail=1,
 * « qui a voté quoi », seulement pour un vote public.
 */
class ExportSondageController extends Controller
{
    public function __invoke(Request $request, Sondage $sondage, Sondages $sondages, ExportSondage $export): Response
    {
        $pg = $request->user();
        abort_unless($sondages->estGestionnaire($sondage, $pg) && $sondages->peutVoirResultats($sondage, $pg), 403);

        $detail = $request->boolean('detail');
        abort_if($detail && $sondage->anonyme, 404);

        if ($detail) {
            Historique::noter('sondage.export_nominatif', $sondage, [], $pg->id);
        }

        $nom = 'sondage-'.$sondage->id.'-'.Str::slug(Str::limit($sondage->titre, 40, '')).($detail ? '-detail' : '').'.csv';

        return response($detail ? $export->detail($sondage) : $export->resultats($sondage), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$nom.'"',
        ]);
    }
}
