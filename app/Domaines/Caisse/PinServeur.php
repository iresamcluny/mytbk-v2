<?php

namespace App\Domaines\Caisse;

use App\Domaines\Amphis\Horloge;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Entite;
use App\Domaines\Droits\Permission;
use App\Domaines\Historique\Historique;
use App\Domaines\Pians\Pians;
use App\Domaines\Reglages\Reglages;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use RuntimeException;

/**
 * PIN serveur (§ 2.4).
 *
 * - Généré par le système (3 à 6 chiffres, réglage « pin.longueur »), jamais choisi : sinon le message
 *   « déjà pris » révélerait le PIN de quelqu'un d'autre.
 * - Stocké sous forme d'empreinte HMAC-SHA256, avec une clé secrète rangée
 *   dans la config (MYTBK_PIN_CLE), hors de la base. Une fuite de la base
 *   seule ne révèle pas les PIN, et on retrouve le serveur directement.
 * - Seule la longueur du réglage est acceptée en caisse : si l'admin la
 *   change, les anciens PIN de longueur différente cessent de marcher et leur
 *   propriétaire en génère un nouveau (Mon PIN le lui dit).
 * - Trop d'essais ratés sur une caisse : blocage temporaire, de plus en plus
 *   long si ça recommence, et chaque essai raté est noté dans l'historique.
 *   Seul le PIN de quelqu'un du bar remet le compteur à zéro.
 */
class PinServeur
{
    /** Longueur du PIN à générer : réglage « pin.longueur » (3 à 6, 3 par défaut). */
    public static function longueur(): int
    {
        return (int) Reglages::valeur('pin.longueur');
    }

    /**
     * Le PIN du PG a-t-il une autre longueur que le réglage actuel ?
     * Il ne fonctionne alors plus en caisse : il doit en générer un nouveau.
     */
    public static function aRegenerer(Pg $pg): bool
    {
        return $pg->pin_hmac !== null && (int) $pg->pin_longueur !== self::longueur();
    }

    /**
     * Quand ce PG pourra changer son PIN, ou null s'il peut le faire maintenant.
     * Le délai (« pin.delai_changement_heures ») empêche de régénérer en boucle
     * pour deviner quels PIN existent : le système évite les PIN déjà pris.
     * Un PIN qui ne marche plus (longueur changée) se remplace toujours.
     */
    public static function prochainChangement(Pg $pg): ?CarbonInterface
    {
        $heures = (int) Reglages::valeur('pin.delai_changement_heures');

        if ($heures <= 0 || $pg->pin_genere_le === null || self::aRegenerer($pg)) {
            return null;
        }

        $date = $pg->pin_genere_le->copy()->addHours($heures);

        return $date->isFuture() ? $date : null;
    }

    /**
     * Génère un nouveau PIN pour ce PG et le renvoie (à afficher une seule fois).
     *
     * @throws PinTropRecent si le dernier changement date de moins de « pin.delai_changement_heures »
     */
    public function generer(Pg $pg): string
    {
        if ($date = self::prochainChangement($pg)) {
            throw new PinTropRecent('Tu as déjà changé ton PIN récemment : tu pourras en générer un nouveau le '.Horloge::afficher($date, 'd/m à H:i').'.');
        }

        $longueur = self::longueur();

        // Avec peu de chiffres, le PIN doit rester unique : on cherche un PIN libre.
        $essais = 0;
        do {
            if (++$essais > 5000) {
                throw new RuntimeException('Plus de PIN libre à cette longueur : augmente « pin.longueur » dans les réglages.');
            }
            $pin = str_pad((string) random_int(0, 10 ** $longueur - 1), $longueur, '0', STR_PAD_LEFT);
            $empreinte = $this->empreinte($pin);
        } while (Pg::where('pin_hmac', $empreinte)->where('id', '!=', $pg->id)->exists());

        $pg->forceFill(['pin_hmac' => $empreinte, 'pin_longueur' => $longueur, 'pin_genere_le' => now()])->save();

        Historique::noter('pin.genere', $pg, [], $pg->id);

        return $pin;
    }

    /**
     * Retrouve le serveur à partir du PIN tapé sur une caisse.
     * Renvoie null si le PIN est faux.
     *
     * Le compteur d'essais ratés de la caisse n'est remis à zéro que par le
     * PIN de quelqu'un qui a sa place à cette caisse (serveur ou zident du
     * bar, trésorier du compte). Le PIN valide d'un autre PG est reconnu
     * (l'action elle-même refusera si elle ne lui est pas permise) mais ne
     * remet rien à zéro : sinon n'importe qui, avec son propre PIN, pourrait
     * essayer ceux des autres sans jamais être bloqué.
     *
     * @throws PinBloque après trop d'essais ratés sur cette caisse
     */
    public function identifier(string $pin, Caisse $caisse): ?Pg
    {
        $cle = 'pin:caisse:'.$caisse->id;
        $this->refuserSiBloque($cle);

        $pg = $this->proprietaire($pin, $caisse->pians->entite);

        if (! $pg) {
            $this->noterEchec($cle, $caisse);

            return null;
        }

        $bar = $caisse->pians;
        $aSaPlace = $pg->aLaPermission(Permission::Buquer, $bar)
            || $pg->aLaPermission(Permission::AnnulerHorsDelai, $bar)
            || $pg->aLaPermission(Permission::Tresorerie, entite: $bar->entite);

        if ($aSaPlace) {
            $this->oublierLesEchecs($cle);
        }

        return $pg;
    }

    /**
     * Retrouve le responsable d'un service à partir de son PIN, pour une
     * action sensible faite sur un écran sans caisse (annuler une commande
     * déjà en préparation). Même PIN, même limite d'essais, mais l'essai
     * compte pour le service et non pour une caisse. Seul le PIN d'un
     * responsable de ce service remet le compteur à zéro.
     *
     * @throws PinBloque après trop d'essais ratés sur ce service
     */
    public function identifierPourService(string $pin, Pians $service): ?Pg
    {
        $cle = 'pin:service:'.$service->id;
        $this->refuserSiBloque($cle);

        $pg = $this->proprietaire($pin, $service->entite);

        if (! $pg) {
            $this->noterEchec($cle, $service);

            return null;
        }

        if ($pg->aLaPermission(Permission::AnnulerHorsDelai, $service)) {
            $this->oublierLesEchecs($cle);
        }

        return $pg;
    }

    /** Le PG actif, et pas ZK sur ce compte, à qui appartient ce PIN, ou null. */
    private function proprietaire(string $pin, Entite $entite): ?Pg
    {
        if (! preg_match('/^\d{'.self::longueur().'}$/', $pin)) {
            return null;
        }

        $pg = Pg::where('pin_hmac', $this->empreinte($pin))->first();

        return $pg && $pg->estActifSansZk($entite) ? $pg : null;
    }

    /** @throws PinBloque tant que le blocage de cette caisse (ou de ce service) court */
    private function refuserSiBloque(string $cle): void
    {
        $reste = (int) Cache::get($cle.':bloque_jusqu_a', 0) - now()->getTimestamp();

        if ($reste > 0) {
            throw new PinBloque('Trop d’essais : réessaie dans '.self::duree($reste).'.');
        }
    }

    /**
     * Un essai raté de plus. Au bout de « pin.essais_max » essais, blocage
     * de « pin.blocage_secondes ». Chaque blocage qui suit sans bon PIN entre
     * deux dure le double du précédent, jusqu'à « pin.blocage_max_secondes » :
     * essayer tous les PIN un par un devient très long.
     */
    private function noterEchec(string $cle, Caisse|Pians $lieu): void
    {
        $base = (int) Reglages::valeur('pin.blocage_secondes');
        $plafond = max($base, (int) Reglages::valeur('pin.blocage_max_secondes'));

        Historique::noter('pin.echec', $lieu, [], null);

        if (RateLimiter::hit($cle, $base) < (int) Reglages::valeur('pin.essais_max')) {
            return;
        }

        // La série de blocages est oubliée quand plus personne ne se trompe pendant un bon moment.
        $serie = (int) Cache::get($cle.':blocages', 0) + 1;
        $duree = (int) min($plafond, $base * 2 ** min($serie - 1, 20));

        Cache::put($cle.':blocages', $serie, $plafond * 6);
        Cache::put($cle.':bloque_jusqu_a', now()->getTimestamp() + $duree, $duree);
        RateLimiter::clear($cle);

        Historique::noter('pin.blocage', $lieu, ['secondes' => $duree, 'blocages_de_suite' => $serie], null);
    }

    private function oublierLesEchecs(string $cle): void
    {
        RateLimiter::clear($cle);
        Cache::forget($cle.':blocages');
    }

    /** « 45 s », « 4 min ». */
    private static function duree(int $secondes): string
    {
        return $secondes < 90 ? $secondes.' s' : ((int) ceil($secondes / 60)).' min';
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
