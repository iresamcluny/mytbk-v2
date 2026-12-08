<?php

namespace App\Http\Middleware;

use App\Domaines\Caisse\EnrolementCaisse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Laisse passer uniquement un PC enregistré comme caisse (cookie avec le
 * jeton machine). La caisse est ensuite disponible dans $request->attributes.
 */
class PosteDeCaisse
{
    public function __construct(private EnrolementCaisse $enrolement) {}

    public function handle(Request $request, Closure $next): Response
    {
        $caisse = $this->enrolement->caisseDuJeton($request->cookie(EnrolementCaisse::COOKIE));

        if (! $caisse) {
            return redirect()->route('caisse.enregistrer');
        }

        $caisse->forceFill(['derniere_activite_le' => now()])->saveQuietly();
        $request->attributes->set('caisse', $caisse);

        return $next($request);
    }
}
