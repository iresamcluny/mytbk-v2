<?php

namespace App\Domaines\Notifications;

use App\Domaines\Annuaire\Pg;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * Notifications poussées sur le téléphone ou le PC (appli installable, § 7.5).
 *
 * Un PG s'abonne depuis Mon compte, appareil par appareil. Une notification
 * qui passe par Pg::canauxDeNotification() part alors aussi en push, avec le
 * même titre, texte et lien que le bandeau d'accueil (trait EnvoiParPush).
 *
 * Les clés VAPID sont dans le .env du serveur (guide envoyer-des-notifications-push.md).
 * Sans clés, le push est simplement éteint : rien ne s'affiche dans Mon compte.
 */
class NotificationsPush
{
    /** Longueur maximale d'une adresse d'abonnement (celle de la table). */
    public const ADRESSE_MAX = 1024;

    /** Une notification non distribuée (téléphone éteint) est abandonnée après un jour. */
    public const DUREE_DE_VIE_SECONDES = 86400;

    /**
     * Services d'envoi des navigateurs (Chrome, Edge, Firefox, Safari).
     * L'adresse d'abonnement vient du navigateur : sans cette liste, le
     * serveur enverrait une requête à n'importe quelle machine. Un « . »
     * en tête veut dire « tous les sous-domaines ».
     */
    public const SERVICES = [
        'fcm.googleapis.com',
        'android.googleapis.com',
        '.push.services.mozilla.com',
        '.notify.windows.com',
        'web.push.apple.com',
        '.push.apple.com',
    ];

    public static function serviceReconnu(string $adresse): bool
    {
        $morceaux = parse_url($adresse);

        // Caractères permis dans une adresse : rien que deux lecteurs
        // d'adresses pourraient comprendre différemment (« \ », espaces).
        if (! preg_match('#^https://[A-Za-z0-9.\-]+(:443)?/[A-Za-z0-9\-._~:/?=&%+]*$#D', $adresse) || ! isset($morceaux['host'])) {
            return false;
        }

        $hote = strtolower($morceaux['host']);

        foreach (self::SERVICES as $service) {
            if ($hote === $service || (str_starts_with($service, '.') && str_ends_with($hote, $service))) {
                return true;
            }
        }

        return false;
    }

    public static function actives(): bool
    {
        return filled(config('webpush.vapid.public_key')) && filled(config('webpush.vapid.private_key'));
    }

    /** La clé publique que le navigateur doit connaître pour s'abonner. */
    public static function clePublique(): ?string
    {
        return self::actives() ? (string) config('webpush.vapid.public_key') : null;
    }

    /**
     * Abonne un appareil du PG. Les valeurs viennent du navigateur : on les contrôle.
     *
     * @param  array{endpoint?: mixed, keys?: array{p256dh?: mixed, auth?: mixed}}  $abonnement
     *
     * @throws AbonnementRefuse
     */
    public function abonner(Pg $pg, array $abonnement): void
    {
        $adresse = $abonnement['endpoint'] ?? null;
        $cle = $abonnement['keys']['p256dh'] ?? null;
        $jeton = $abonnement['keys']['auth'] ?? null;

        if (! self::actives()) {
            throw new AbonnementRefuse('Les notifications ne sont pas encore branchées sur ce site.');
        }
        if (! is_string($adresse) || ! str_starts_with($adresse, 'https://') || mb_strlen($adresse) > self::ADRESSE_MAX || ! self::serviceReconnu($adresse)) {
            throw new AbonnementRefuse('Ce navigateur a donné une adresse de notification invalide.');
        }
        if (! is_string($cle) || ! is_string($jeton) || $cle === '' || $jeton === '' || strlen($cle) > 255 || strlen($jeton) > 255) {
            throw new AbonnementRefuse('Ce navigateur a donné des clés de notification invalides.');
        }

        $pg->updatePushSubscription($adresse, $cle, $jeton, 'aes128gcm');
    }

    /** Désabonne un appareil du PG (jamais celui d'un autre). */
    public function desabonner(Pg $pg, string $adresse): void
    {
        $pg->pushSubscriptions()->where('endpoint', $adresse)->delete();
    }

    /**
     * Le message poussé, à partir de la version « bandeau » de la notification.
     *
     * @param  array{titre: string, texte: string, lien?: string|null}  $contenu
     */
    public static function message(array $contenu): WebPushMessage
    {
        return (new WebPushMessage)
            ->title($contenu['titre'])
            ->body($contenu['texte'])
            ->icon('/icones/icone-192.png')
            ->lang('fr')
            ->data(['url' => $contenu['lien'] ?? route('accueil')])
            ->options(['TTL' => self::DUREE_DE_VIE_SECONDES]);
    }
}
