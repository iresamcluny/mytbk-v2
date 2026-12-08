<?php

namespace App\Http\Controllers;

use App\Domaines\Annuaire\ImportDeComptes;
use Symfony\Component\HttpFoundation\Response;

/** Modèle CSV téléchargeable de l'import de comptes (§ 2.5). */
class ModeleImportController extends Controller
{
    public function __invoke(): Response
    {
        return response(ImportDeComptes::modeleCsv(), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="modele-import-comptes.csv"',
        ]);
    }
}
