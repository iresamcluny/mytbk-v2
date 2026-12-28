<?php

namespace App\Http\Controllers;

use App\Domaines\Rechargement\RechargementEnLigne;
use App\Domaines\Rechargement\RechargementsEnLigne;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Le payeur revient de HelloAsso : on relit tout de suite le paiement (sans
 * attendre la notification). L'adresse contient notre référence (un uuid
 * impossible à deviner) ; la page ne montre ni nom ni solde, car elle peut
 * s'ouvrir sur le téléphone d'un client sans compte connecté (QR code de la
 * caisse). Le PG connecté, lui, retourne sur sa page de rechargement.
 */
class RetourHelloAssoController extends Controller
{
    public function __invoke(Request $request, RechargementEnLigne $rechargement, RechargementsEnLigne $rechargements): RedirectResponse|View
    {
        $rechargement = $rechargements->verifier($rechargement);
        // Adresse « echec » donnée à HelloAsso (erreur, retour en arrière), ou « code=refused » ajouté par lui.
        // Ça ne change que le message : seul le paiement relu ci-dessus crédite un compte.
        $echec = ! $rechargement->estPaye() && ($request->routeIs('recharger.echec') || $request->query('code') === 'refused');

        if (Auth::id() === $rechargement->pg_id && $rechargement->origine === RechargementEnLigne::ORIGINE_COMPTE) {
            return redirect()->route('recharger')->with('retour', $rechargement->uuid)->with('echec', $echec);
        }

        return view('ecrans.rechargement.retour', ['rechargement' => $rechargement, 'echec' => $echec]);
    }
}
