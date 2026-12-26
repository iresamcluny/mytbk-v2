<?php

namespace App\Http\Controllers;

use App\Domaines\Caisse\FeuilleDeSecours;
use Symfony\Component\HttpFoundation\Response;

/** Modèle CSV de la feuille de secours (ventes notées sur papier). */
class ModeleSecoursController extends Controller
{
    public function __invoke(): Response
    {
        return response(FeuilleDeSecours::modeleCsv(), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="modele-feuille-secours.csv"',
        ]);
    }
}
