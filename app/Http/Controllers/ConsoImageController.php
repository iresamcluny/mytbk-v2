<?php

namespace App\Http\Controllers;

use App\Domaines\Caisse\EnrolementCaisse;
use App\Domaines\Caisse\ImagesConso;
use App\Domaines\Caisse\Produit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Sert l'image d'une tuile (le logo d'une bière). Le fichier n'est pas dans
 * le dossier public : seuls un PG connecté ou un PC enregistré comme caisse le
 * reçoivent. Le type est celui que le site a écrit lui-même après avoir
 * recompressé l'image, jamais celui qu'avait le fichier envoyé.
 *
 * L'adresse porte une version (?v=…) qui change avec l'image : le navigateur
 * peut donc la garder longtemps sans jamais montrer l'ancienne.
 */
class ConsoImageController extends Controller
{
    public function __invoke(Request $request, Produit $produit, ImagesConso $images, EnrolementCaisse $enrolement): BinaryFileResponse
    {
        $autorise = Auth::check() || $enrolement->caisseDuJeton($request->cookie(EnrolementCaisse::COOKIE)) !== null;
        abort_unless($autorise, 404);

        $chemin = $images->chemin($produit);
        abort_if($chemin === null, 404);

        return response()->file($chemin, [
            'Content-Type' => $images->type($produit),
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, max-age=604800',
        ]);
    }
}
