<?php

namespace App\Domaines\Annuaire;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Fermer les connexions d'un PG ouvertes ailleurs, quand son mot de passe
 * change : un PC de l'école resté ouvert ou un téléphone prêté ne doit pas
 * le rester. Les cases « se souvenir de moi » déjà posées ne valent plus.
 */
class SessionsDuPg
{
    public function fermerLesAutres(Pg $pg): void
    {
        $pg->forceFill(['remember_token' => Str::random(60)])->save();

        $courante = null;

        if (Auth::id() === $pg->id) {
            // L'appareil qui fait le changement reste connecté, lui.
            if (request()->cookies->has(Auth::guard('web')->getRecallerName())) {
                // Reconnecter change le jeton des formulaires : on garde celui de la page ouverte,
                // sinon l'action suivante (déconnexion comprise) dit « page expirée ».
                $jeton = session()->token();
                Auth::login($pg, remember: true);
                session()->put('_token', $jeton);
            }

            $courante = session()->getId();
        }

        DB::table(config('session.table', 'sessions'))
            ->where('user_id', $pg->id)
            ->when($courante, fn ($q) => $q->where('id', '!=', $courante))
            ->delete();
    }
}
