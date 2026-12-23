<?php

namespace App\Http\Controllers;

use App\Domaines\Biaude\FichiersBiaude;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Sert le modèle 3D, les images d'exemple et les polices du configurateur de
 * biaude (droit « voir-qveur » vérifié dans la route). Ces fichiers ne sont
 * pas dans le dossier public : leur licence interdit de les redistribuer.
 */
class BiaudeFichierController extends Controller
{
    public function __invoke(string $nom, FichiersBiaude $fichiers): BinaryFileResponse
    {
        $chemin = $fichiers->chemin($nom);
        abort_if($chemin === null, 404);

        return response()->file($chemin, [
            'Content-Type' => $fichiers->type($nom),
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, max-age=604800',
        ]);
    }
}
