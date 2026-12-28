<?php

namespace App\Domaines\Navigation;

use App\Http\Controllers\ConfirmationEmailController;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Throwable;

/**
 * Où va le PG après la connexion, la charte ou une annonce importante : la page
 * qu'il ouvrait quand il a été interrompu, sinon l'accueil.
 *
 * Un fichier (PDF, CSV, V-card, image : servi par un contrôleur) n'est pas une
 * page : l'ouvrir ici afficherait son contenu brut à la place du site. On va à
 * l'accueil. Seul le lien de changement de mail passe par un contrôleur ET
 * mène à une page.
 */
final class PageVoulue
{
    public static function adresse(): string
    {
        $voulue = (string) session()->pull('url.intended');

        return $voulue === '' || self::estUnFichier($voulue) ? route('accueil') : $voulue;
    }

    private static function estUnFichier(string $adresse): bool
    {
        try {
            $controleur = Route::getRoutes()->match(Request::create($adresse))->getControllerClass();
        } catch (Throwable) {
            return false;
        }

        return $controleur !== null
            && is_subclass_of($controleur, Controller::class)
            && $controleur !== ConfirmationEmailController::class;
    }
}
