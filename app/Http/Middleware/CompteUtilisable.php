<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Déconnecte un PG dont le compte a été désactivé ou archivé pendant qu'il
 * était connecté. (Un compte bloqué « ZK » peut encore se connecter, pour
 * recharger.)
 */
class CompteUtilisable
{
    public function handle(Request $request, Closure $next): Response
    {
        $pg = $request->user();

        if ($pg && ! $pg->etat->peutSeConnecter()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('status', 'Ce compte est '.mb_strtolower($pg->etat->libelle()).'. Contacte l’I-Resam.');
        }

        return $next($request);
    }
}
