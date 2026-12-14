<?php

namespace App\Http\Controllers;

use App\Domaines\Annonces\AnnonceImage;
use App\Domaines\Annonces\Annonces;
use App\Domaines\Annonces\ImagesAnnonce;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Sert l'image d'une annonce. Le fichier n'est pas dans le dossier public :
 * seul un PG connecté le reçoit, et seulement si l'annonce est en ligne (ceux
 * qui gèrent les annonces voient aussi les brouillons). Le type est celui que
 * le site a écrit lui-même après avoir recompressé l'image, jamais celui
 * qu'avait le fichier envoyé.
 */
class AnnonceImageController extends Controller
{
    public function __invoke(AnnonceImage $image, Annonces $annonces, ImagesAnnonce $images): BinaryFileResponse
    {
        abort_unless($annonces->peutVoir(Auth::user(), $image->annonce), 404);
        $chemin = $images->chemin($image);
        abort_if($chemin === null, 404);

        return response()->file($chemin, [
            'Content-Type' => $image->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }
}
