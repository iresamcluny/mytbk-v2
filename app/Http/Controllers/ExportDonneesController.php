<?php

namespace App\Http\Controllers;

use App\Domaines\Amphis\Horloge;
use App\Domaines\Historique\Historique;
use App\Domaines\Rgpd\ExportDonnees;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** « Télécharger mes données » (droit d'accès et de portabilité, § 2.7). */
class ExportDonneesController extends Controller
{
    public function __invoke(Request $request, ExportDonnees $export): Response
    {
        $pg = $request->user();
        $contenu = json_encode($export->pour($pg), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        Historique::noter('rgpd.donnees_exportees', $pg, [], $pg->id);

        return response($contenu, 200, [
            'Content-Type' => 'application/json; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="mes-donnees-mytbk-'.Horloge::aujourdhui().'.json"',
        ]);
    }
}
