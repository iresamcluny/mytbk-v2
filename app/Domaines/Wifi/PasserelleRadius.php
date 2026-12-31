<?php

namespace App\Domaines\Wifi;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Le seul endroit qui parle à la passerelle posée sur le serveur RADIUS
 * (`services/radius/mytbk-radius.php` dans l'ancien dépôt mytbk). Elle ne fait
 * que lire la base RADIUS. Trois actions : `verify` (ce mot de passe est-il le
 * bon ?), `snapshot` (un compte) et `network` (des totaux sans nom).
 *
 * Rien de ce qui passe par ici (jeton, mot de passe, réponse) n'est écrit
 * dans les logs ni dans un message d'erreur : aucune exception d'origine n'est
 * chaînée, elle pourrait contenir la requête.
 */
class PasserelleRadius
{
    public function estConfiguree(): bool
    {
        return str_starts_with((string) config('services.wifi.url'), 'https://')
            && strlen((string) config('services.wifi.jeton')) >= 64;
    }

    /**
     * @param  array<string, string>  $donnees
     * @return array<string, mixed>
     *
     * @throws PasserelleIndisponible
     */
    public function appeler(string $action, array $donnees = []): array
    {
        if (! $this->estConfiguree()) {
            throw new PasserelleIndisponible('Passerelle Wi-Fi non configurée.');
        }

        $requete = Http::withToken((string) config('services.wifi.jeton'))
            ->connectTimeout(2)->timeout(5)->withoutRedirecting()->acceptJson();

        if ($certificat = config('services.wifi.certificat')) {
            $requete = $requete->withOptions(['verify' => $certificat]);
        }

        try {
            $reponse = $requete->post((string) config('services.wifi.url'), ['action' => $action] + $donnees);
        } catch (ConnectionException) {
            throw new PasserelleIndisponible('Passerelle Wi-Fi injoignable.');
        }

        $corps = $reponse->status() === 200 ? $reponse->json() : null;
        if (! is_array($corps) || ! is_bool($corps['ok'] ?? null)) {
            throw new PasserelleIndisponible('Réponse de la passerelle Wi-Fi illisible (HTTP '.$reponse->status().').');
        }

        return $corps;
    }
}
