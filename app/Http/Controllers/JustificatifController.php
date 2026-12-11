<?php

namespace App\Http\Controllers;

use App\Domaines\Justificatifs\Justificatif;
use App\Domaines\Justificatifs\Justificatifs;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Sert le fichier d'un justificatif (photo ou PDF) aux seules personnes qui y
 * ont droit : l'auteur, le bar concerné, les harpag's de l'entité, les admins.
 */
class JustificatifController extends Controller
{
    public function __invoke(Justificatif $justificatif, Justificatifs $justificatifs): BinaryFileResponse
    {
        abort_unless($justificatifs->peutVoir(Auth::user(), $justificatif), 403);

        $chemin = $justificatifs->chemin($justificatif);
        abort_if($chemin === null, 404, 'Pas de fichier pour cette pièce.');

        return response()->file($chemin, [
            'Content-Type' => $justificatif->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
            'Content-Disposition' => 'inline; filename="piece-'.$justificatif->id.'.'.pathinfo($justificatif->fichier, PATHINFO_EXTENSION).'"',
        ]);
    }
}
