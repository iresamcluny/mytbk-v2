<?php

namespace App\Domaines\Rechargement;

use App\Domaines\Reglages\Reglages;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

/**
 * Le seul endroit qui parle à l'API HelloAsso (v5), avec les identifiants des
 * réglages « helloasso.* ». Documentation : https://dev.helloasso.com
 *
 * - Jeton OAuth2 (client_credentials), gardé chiffré en cache jusqu'à
 *   1 minute avant son expiration (30 minutes chez HelloAsso).
 * - Créer un paiement (« checkout intent ») et le relire.
 *
 * Aucune décision d'argent ici : voir RechargementsEnLigne. Rien de ce qui
 * passe par ici (secret, jeton, réponse brute) n'est écrit dans les logs ni
 * dans un message d'erreur.
 */
class HelloAsso
{
    /** Délai maximum d'une requête, en secondes. */
    private const DELAI = 10;

    /** Le nom court d'une organisation : on refuse tout le reste (il finit dans une adresse). */
    public const FORMAT_ORGANISATION = '/^[a-z0-9][a-z0-9-]{0,119}$/';

    /** Les identifiants et l'organisation sont-ils remplis ? */
    public function estConfigure(): bool
    {
        return $this->organisation() !== null
            && filled(Reglages::valeur('helloasso.client_id'))
            && filled(Reglages::valeur('helloasso.client_secret'));
    }

    /** L'organisation qui encaisse (réglage), ou null si vide ou mal écrite. */
    public function organisation(): ?string
    {
        $organisation = mb_strtolower(trim((string) Reglages::valeur('helloasso.organisation')));

        return preg_match(self::FORMAT_ORGANISATION, $organisation) === 1 ? $organisation : null;
    }

    public function bacASable(): bool
    {
        return (int) Reglages::valeur('helloasso.bac_a_sable') === 1;
    }

    /** Un lien de paiement vient-il bien de HelloAsso ? (On n'envoie jamais un PG ailleurs.) */
    public static function lienDeConfiance(string $lien): bool
    {
        $morceaux = parse_url($lien);
        $hote = mb_strtolower($morceaux['host'] ?? '');

        return ($morceaux['scheme'] ?? '') === 'https'
            && ($hote === 'helloasso.com' || str_ends_with($hote, '.helloasso.com')
                || $hote === 'helloasso-sandbox.com' || str_ends_with($hote, '.helloasso-sandbox.com'));
    }

    /**
     * Ouvre un paiement chez HelloAsso.
     *
     * @return array{id: int, lien: string}
     *
     * @throws HelloAssoIndisponible
     */
    public function creerPaiement(string $organisation, bool $bacASable, int $centimes, string $libelle, string $reference, string $retour, string $abandon, string $erreur): array
    {
        $reponse = $this->appeler($bacASable, fn (PendingRequest $http) => $http->post($this->urlOrganisation($organisation, $bacASable).'/checkout-intents', [
            'totalAmount' => $centimes,
            'initialAmount' => $centimes,
            'itemName' => mb_substr($libelle, 0, 250),
            'backUrl' => $abandon,
            'errorUrl' => $erreur,
            'returnUrl' => $retour,
            'containsDonation' => false,
            // Notre référence : HelloAsso la renvoie à la relecture et dans ses notifications.
            'metadata' => ['mytbk' => $reference],
        ]));

        $id = $reponse['id'] ?? null;
        $lien = $reponse['redirectUrl'] ?? null;

        if (! is_int($id) || ! is_string($lien) || ! self::lienDeConfiance($lien)) {
            throw new HelloAssoIndisponible('HelloAsso a répondu sans lien de paiement valable.');
        }

        return ['id' => $id, 'lien' => $lien];
    }

    /**
     * Relit un paiement chez HelloAsso. La commande (« order ») n'y est que si
     * le paiement a été autorisé.
     *
     * @return array<string, mixed>
     *
     * @throws HelloAssoIndisponible
     */
    public function lirePaiement(string $organisation, bool $bacASable, int $checkoutIntentId): array
    {
        return $this->appeler($bacASable, fn (PendingRequest $http) => $http->get($this->urlOrganisation($organisation, $bacASable).'/checkout-intents/'.$checkoutIntentId));
    }

    /**
     * @param  callable(PendingRequest): Response  $requete
     * @return array<string, mixed>
     */
    private function appeler(bool $bacASable, callable $requete): array
    {
        try {
            $reponse = $requete(Http::acceptJson()->asJson()->timeout(self::DELAI)->withToken($this->jeton($bacASable)));

            // Jeton refusé (révoqué, identifiants changés) : on en redemande un, une fois.
            if ($reponse->status() === 401) {
                Cache::forget($this->cleDuJeton($bacASable));
                $reponse = $requete(Http::acceptJson()->asJson()->timeout(self::DELAI)->withToken($this->jeton($bacASable)));
            }
        } catch (ConnectionException) {
            throw new HelloAssoIndisponible('HelloAsso ne répond pas.');
        }

        if (! $reponse->successful() || ! is_array($reponse->json())) {
            throw new HelloAssoIndisponible('HelloAsso a refusé la demande (code '.$reponse->status().').');
        }

        return $reponse->json();
    }

    private function jeton(bool $bacASable): string
    {
        $cle = $this->cleDuJeton($bacASable);
        $enCache = Cache::get($cle);
        if (is_string($enCache)) {
            return Crypt::decryptString($enCache);
        }

        try {
            $reponse = Http::asForm()->acceptJson()->timeout(self::DELAI)->post($this->urlRacine($bacASable).'/oauth2/token', [
                'grant_type' => 'client_credentials',
                'client_id' => (string) Reglages::valeur('helloasso.client_id'),
                'client_secret' => (string) Reglages::valeur('helloasso.client_secret'),
            ]);
        } catch (ConnectionException) {
            throw new HelloAssoIndisponible('HelloAsso ne répond pas.');
        }

        $jeton = $reponse->json('access_token');
        if (! $reponse->successful() || ! is_string($jeton) || $jeton === '') {
            throw new HelloAssoIndisponible('HelloAsso a refusé les identifiants d’API (code '.$reponse->status().') : vérifie-les dans les réglages.');
        }

        $duree = max(60, (int) $reponse->json('expires_in', 1800) - 60);
        Cache::put($cle, Crypt::encryptString($jeton), $duree);

        return $jeton;
    }

    /** Le jeton dépend des identifiants : en changer en demande un nouveau. */
    private function cleDuJeton(bool $bacASable): string
    {
        return 'helloasso.jeton.'.hash('sha256', ($bacASable ? 'bac' : 'prod').'|'.Reglages::valeur('helloasso.client_id').'|'.Reglages::valeur('helloasso.client_secret'));
    }

    private function urlRacine(bool $bacASable): string
    {
        return $bacASable ? 'https://api.helloasso-sandbox.com' : 'https://api.helloasso.com';
    }

    private function urlOrganisation(string $organisation, bool $bacASable): string
    {
        if (preg_match(self::FORMAT_ORGANISATION, $organisation) !== 1) {
            throw new HelloAssoIndisponible('Le nom court de l’organisation HelloAsso est mal écrit.');
        }

        return $this->urlRacine($bacASable).'/v5/organizations/'.$organisation;
    }
}
