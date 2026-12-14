<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Les en-têtes de sécurité envoyés avec chaque réponse du site.
 *
 * - le site ne s'affiche pas dans le cadre (iframe) d'un autre site : pas de
 *   page piégée qui fait cliquer « Envoyer » ou « Buquer » à l'insu du PG ;
 * - le navigateur ne devine pas le type d'un fichier (un fichier déposé ne
 *   devient pas une page ou un script) ;
 * - l'adresse complète d'une page ne part pas vers un autre site (certaines
 *   adresses sont secrètes : écran public des commandes, retour de paiement) ;
 * - caméra réservée au site lui-même (scan des codes-barres), micro, position
 *   et paiement du navigateur coupés ;
 * - en HTTPS, le navigateur retient de ne plus jamais revenir en HTTP.
 *
 * Une réponse qui pose déjà un de ces en-têtes (fichiers servis par les
 * contrôleurs, avec leur propre Content-Security-Policy) garde le sien.
 */
class EntetesDeSecurite
{
    public const ENTETES = [
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'SAMEORIGIN',
        'Content-Security-Policy' => "frame-ancestors 'self'",
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'Permissions-Policy' => 'camera=(self), microphone=(), geolocation=(), payment=()',
    ];

    /** Un an. Sans « includeSubDomains » : les autres sites du domaine ne sont pas les nôtres. */
    public const HSTS = 'max-age=31536000';

    public function handle(Request $request, Closure $next): Response
    {
        $reponse = $next($request);

        foreach (self::ENTETES as $nom => $valeur) {
            if (! $reponse->headers->has($nom)) {
                $reponse->headers->set($nom, $valeur);
            }
        }

        if ($request->isSecure() && ! $reponse->headers->has('Strict-Transport-Security')) {
            $reponse->headers->set('Strict-Transport-Security', self::HSTS);
        }

        // Inutile de dire quelle version de PHP tourne.
        if (! headers_sent()) {
            header_remove('X-Powered-By');
        }

        return $reponse;
    }
}
