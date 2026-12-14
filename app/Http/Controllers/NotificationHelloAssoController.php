<?php

namespace App\Http\Controllers;

use App\Domaines\Rechargement\RechargementsEnLigne;
use App\Domaines\Reglages\Reglages;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * Notifications de HelloAsso (« webhook »), sans connexion ni jeton CSRF.
 *
 * Défenses, dans l'ordre :
 * 1. taille du message bornée, limitation de débit (route) ;
 * 2. adresse IP d'origine, si le réglage helloasso.ip_autorisees est rempli ;
 * 3. signature HMAC-SHA256 du corps (en-tête x-ha-signature), si le réglage
 *    helloasso.cle_signature est rempli ;
 * 4. surtout : le contenu n'est JAMAIS cru. Il sert seulement à savoir quel
 *    paiement relire chez HelloAsso, avec nos identifiants, avant tout crédit
 *    (RechargementsEnLigne::verifier).
 *
 * Rien du message (ni nom, ni mail du payeur) n'est écrit dans les logs.
 */
class NotificationHelloAssoController extends Controller
{
    private const TAILLE_MAX = 65536;

    public function __invoke(Request $request, RechargementsEnLigne $rechargements): Response
    {
        $corps = $request->getContent();
        abort_if(strlen($corps) > self::TAILLE_MAX, 413);

        $ips = array_filter(array_map('trim', explode(',', (string) Reglages::valeur('helloasso.ip_autorisees'))));
        if ($ips !== [] && ! in_array($request->ip(), $ips, true)) {
            Log::warning('HelloAsso : notification refusée (adresse IP inconnue)', ['ip' => $request->ip()]);
            abort(403);
        }

        $cle = Reglages::valeur('helloasso.cle_signature');
        if (filled($cle)) {
            $signature = $request->header('x-ha-signature');
            if (! is_string($signature) || ! hash_equals(hash_hmac('sha256', $corps, (string) $cle), strtolower(trim($signature)))) {
                Log::warning('HelloAsso : notification refusée (signature invalide)', ['ip' => $request->ip()]);
                abort(403);
            }
        }

        $notification = json_decode($corps, true);
        if (is_array($notification)) {
            $rechargements->depuisNotification($notification);
        }

        // Toujours « reçu » : HelloAsso n'a pas à savoir ce qu'on en a fait.
        return response('OK', 200);
    }
}
