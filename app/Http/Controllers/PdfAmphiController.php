<?php

namespace App\Http\Controllers;

use App\Domaines\Amphis\DepotsPdf;
use App\Domaines\Amphis\DroitsAmphis;
use App\Domaines\Amphis\ReservationAmphi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Sert le PDF d'une réservation d'amphi à son auteur et au gestionnaire de
 * l'amphi, jamais aux autres. « ?telecharger=1 » le télécharge au lieu de
 * l'ouvrir (la page de projection l'ouvre dans un cadre).
 */
class PdfAmphiController extends Controller
{
    public function __invoke(Request $request, ReservationAmphi $reservation, DroitsAmphis $droits, DepotsPdf $pdf): BinaryFileResponse
    {
        abort_unless($droits->peutVoirLePdf(Auth::user(), $reservation), 403);
        $chemin = $pdf->chemin($reservation);
        abort_if($chemin === null, 404, 'Pas de PDF pour cette réservation.');

        $nom = Str::slug($reservation->titre) ?: 'presentation';

        return response()->file($chemin, [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'",
            'Content-Disposition' => ($request->boolean('telecharger') ? 'attachment' : 'inline').'; filename="'.$nom.'.pdf"',
        ]);
    }
}
