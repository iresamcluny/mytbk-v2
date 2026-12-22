<?php

namespace App\Http\Controllers;

use App\Domaines\Aide\Tutos;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Télécharge le PDF d'un tuto (bulle « i » d'une page, page Aide). Chacun
 * ne télécharge que les tutos de ses rôles (Tutos::visiblePar) : pour un autre,
 * la réponse est la même que pour un tuto qui n'existe pas. La clé n'est jamais collée telle quelle dans un chemin : elle doit être au
 * catalogue.
 */
class TutoController extends Controller
{
    public function __invoke(Request $request, string $tuto, Tutos $tutos): BinaryFileResponse
    {
        $chemin = $tutos->chemin($tuto);
        abort_if($chemin === null || ! is_file($chemin) || ! $tutos->visiblePar($request->user(), $tuto), 404);

        return response()->download($chemin, 'mytbk-'.$tuto.'.pdf', [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
