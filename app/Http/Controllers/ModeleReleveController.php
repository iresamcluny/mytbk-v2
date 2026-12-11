<?php

namespace App\Http\Controllers;

use App\Domaines\CarteBleue\CarteBleue;
use Symfony\Component\HttpFoundation\Response;

/** Modèle CSV téléchargeable de l'import du relevé bancaire de la carte bleue (§ 4.2). */
class ModeleReleveController extends Controller
{
    public function __invoke(): Response
    {
        return response(CarteBleue::modeleReleveCsv(), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="modele-releve-bancaire.csv"',
        ]);
    }
}
