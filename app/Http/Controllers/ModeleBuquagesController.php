<?php

namespace App\Http\Controllers;

use App\Domaines\Harpags\BuquagesDeService;
use Symfony\Component\HttpFoundation\Response;

/** Modèle CSV téléchargeable de l'import de buquages au nom d'un service (§ 3.5 et 4.1). */
class ModeleBuquagesController extends Controller
{
    public function __invoke(): Response
    {
        return response(BuquagesDeService::modeleCsv(), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="modele-buquages-service.csv"',
        ]);
    }
}
