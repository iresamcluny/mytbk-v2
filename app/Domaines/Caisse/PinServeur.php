<?php

namespace App\Domaines\Caisse;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Historique\Historique;
use App\Domaines\Pians\Pians;
use App\Domaines\Reglages\Reglages;
use Illuminate\Support\Facades\RateLimiter;
use RuntimeException;

/**
 * PIN serveur (§ 2.4).
 *
 * - Généré par le système (6 chiffres), jamais choisi : sinon le message
 *   « déjà pris » révélerait le PIN de quelqu'un d'autre.
 * - Stocké sous forme d'empreinte HMAC-SHA256, avec une clé secrète rangée
 *   dans la config (MYTBK_PIN_CLE), hors de la base. Une fuite de la base
 *   seule ne révèle pas les PIN, et on retrouve le serveur directement.
 * - Trop d'essais ratés sur une caisse : blocage temporaire, et chaque
 *   essai raté est noté dans l'historique.
 */
class PinServeur
{
    public const LONGUEUR = 6;

    /** Génère un nouveau PIN pour ce PG et le renvoie (à afficher une seule fois). */
    public function generer(Pg $pg): string
    {
        do {
            $pin = str_pad((string) random_int(0, 10 ** self::LONGUEUR - 1), self::LONGUEUR, '0', STR_PAD_LEFT);
            $empreinte = $this->empreinte($pin);
        } while (Pg::where('pin_hmac', $empreinte)->where('id', '!=', $pg->id)->exists());

        $pg->forceFill(['pin_hmac' => $empreinte, 'pin_genere_le' => now()])->save();

        Historique::noter('pin.genere', $pg, [], $pg->id);

        return $pin;
    }

    /**
     * Retrouve le serveur à partir du PIN tapé sur une caisse.
     * Renvoie null si le PIN est faux.
     *
     * @throws PinBloque après trop d'essais ratés sur cette caisse
     */
    public function identifier(string $pin, Caisse $caisse): ?Pg
    {
        $cle = 'pin:caisse:'.$caisse->id;
        $essaisMax = (int) Reglages::valeur('pin.essais_max');

        if (RateLimiter::tooManyAttempts($cle, $essaisMax)) {
            throw new PinBloque('Trop d’essais : réessaie dans '.RateLimiter::availableIn($cle).' s.');
        }

        $pg = preg_match('/^\d{'.self::LONGUEUR.'}$/', $pin)
            ? Pg::where('pin_hmac', $this->empreinte($pin))->first()
            : null;

        if (! $pg || $pg->etat !== EtatCompte::Actif) {
            RateLimiter::hit($cle, (int) Reglages::valeur('pin.blocage_secondes'));
            Historique::noter('pin.echec', $caisse, [], null);

            return null;
        }

        RateLimiter::clear($cle);

        return $pg;
    }

    /**
     * Retrouve le responsable d'un service à partir de son PIN, pour une
     * action sensible faite sur un écran sans caisse (annuler une commande
     * déjà en préparation). Même PIN, même limite d'essais, mais l'essai
     * compte pour le service et non pour une caisse.
     *
     * @throws PinBloque après trop d'essais ratés sur ce service
     */
    public function identifierPourService(string $pin, Pians $service): ?Pg
    {
        $cle = 'pin:service:'.$service->id;
        $essaisMax = (int) Reglages::valeur('pin.essais_max');

        if (RateLimiter::tooManyAttempts($cle, $essaisMax)) {
            throw new PinBloque('Trop d’essais : réessaie dans '.RateLimiter::availableIn($cle).' s.');
        }

        $pg = preg_match('/^\d{'.self::LONGUEUR.'}$/', $pin)
            ? Pg::where('pin_hmac', $this->empreinte($pin))->first()
            : null;

        if (! $pg || $pg->etat !== EtatCompte::Actif) {
            RateLimiter::hit($cle, (int) Reglages::valeur('pin.blocage_secondes'));
            Historique::noter('pin.echec', $service, [], null);

            return null;
        }

        RateLimiter::clear($cle);

        return $pg;
    }

    private function empreinte(string $pin): string
    {
        $cleSecrete = config('mytbk.pin_cle');

        if (! $cleSecrete) {
            throw new RuntimeException('MYTBK_PIN_CLE manque dans le .env (voir LISEZMOI.md).');
        }

        return hash_hmac('sha256', $pin, $cleSecrete);
    }
}
