<?php

namespace App\Http\Controllers;

use App\Domaines\Annuaire\ChangementEmail;
use App\Domaines\Annuaire\ChangementEmailRefuse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;

/** Lien reçu à la nouvelle adresse : lien signé, et PG connecté (voir ChangementEmail::confirmer). */
class ConfirmationEmailController extends Controller
{
    public function __invoke(string $jeton, ChangementEmail $changements): RedirectResponse
    {
        try {
            $changements->confirmer(Auth::user(), $jeton);
        } catch (ChangementEmailRefuse $e) {
            // Le message est dans la section « Adresse mail », plus bas que l'écran d'un téléphone.
            return redirect()->route('settings.compte')->withFragment('adresse-mail')->with('erreur-email', $e->getMessage());
        }

        return redirect()->route('settings.compte')->with('message', 'Ton adresse mail est changée.');
    }
}
