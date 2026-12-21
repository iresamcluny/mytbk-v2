<?php

namespace App\Http\Controllers;

use App\Domaines\Aide\Tutos;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Télécharge le PDF d'un tuto (bulle « i » d'une page, page Aide). Tout PG
 * connecté peut lire tous les tutos : ils ne montrent que de fausses données.
 * La clé n'est jamais collée telle quelle dans un chemin : elle doit être au
 * catalogue.
 */
class TutoController extends Controller
{
    public function __invoke(string $tuto, Tutos $tutos): BinaryFileResponse
    {
        $chemin = $tutos->chemin($tuto);
        abort_if($chemin === null || ! is_file($chemin), 404);

        return response()->download($chemin, 'mytbk-'.$tuto.'.pdf', [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
