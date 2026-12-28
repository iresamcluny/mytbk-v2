<?php

namespace App\Http\Controllers;

use App\Domaines\Caisse\FeuilleDeSecours;
use App\Domaines\Pians\Pians;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Modèle CSV de la feuille de secours (ventes notées sur papier). */
class ModeleSecoursController extends Controller
{
    public function __invoke(Request $requete): Response
    {
        return response(FeuilleDeSecours::modeleCsv(Pians::find($requete->integer('bar'))), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="modele-feuille-secours.csv"',
        ]);
    }
}
