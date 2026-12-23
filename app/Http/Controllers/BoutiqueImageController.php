<?php

namespace App\Http\Controllers;

use App\Domaines\Boutique\BoutiqueArticle;
use App\Domaines\Boutique\ImagesBoutique;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Sert l'image d'un article de l'e-boutique à un PG connecté (route sous
 * « auth »). Le fichier n'est pas dans le dossier public ; son type est celui
 * que le site a écrit lui-même après avoir recompressé l'image.
 */
class BoutiqueImageController extends Controller
{
    public function __invoke(BoutiqueArticle $article, ImagesBoutique $images): BinaryFileResponse
    {
        $chemin = $images->chemin($article);
        abort_if($chemin === null, 404);

        return response()->file($chemin, [
            'Content-Type' => $images->type($article),
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, max-age=604800',
        ]);
    }
}
