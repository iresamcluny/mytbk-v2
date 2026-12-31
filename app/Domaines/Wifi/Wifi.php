<?php

namespace App\Domaines\Wifi;

use App\Domaines\Amphis\Horloge;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Historique\Historique;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * « Mon Wi-Fi » : un PG associe son compte Wi-Fi IRESAM en prouvant qu'il en
 * connaît le mot de passe, puis voit l'état de son accès et ses appareils.
 * Tout le monde voit les chiffres du réseau, sans détail des bornes ni des
 * appareils. Le site ne coupe et ne modifie aucun accès.
 *
 * On ne garde que le lien et les noms d'appareils. De la réponse de la
 * passerelle, on ne retient que ce qui est affiché (ni adresse IP, ni borne,
 * ni historique des sessions).
 */
class Wifi
{
    /** Essais de mot de passe permis par quart d'heure : par PG, puis par identifiant visé. */
    public const ESSAIS_PAR_PG = 5;

    public const ESSAIS_PAR_IDENTIFIANT = 10;

    public const NOM_APPAREIL_MAX = 40;

    public function __construct(private PasserelleRadius $passerelle) {}

    public function compteDe(Pg $pg): ?WifiCompte
    {
        return WifiCompte::query()->where('pg_id', $pg->id)->first();
    }

    /**
     * Associe le compte Wi-Fi au PG. Le mot de passe est transmis à la
     * passerelle puis oublié. S'il était associé à un autre PG, il change de
     * mains : celui qui connaît le mot de passe aujourd'hui l'emporte.
     *
     * @throws WifiRefuse|PasserelleIndisponible
     */
    public function associer(Pg $pg, string $identifiant, #[\SensitiveParameter] string $motDePasse): void
    {
        $identifiant = trim($identifiant);
        if ($identifiant === '' || mb_strlen($identifiant) > 253 || $motDePasse === '' || strlen($motDePasse) > 1024
            || preg_match('/[\x00-\x1f]/', $identifiant)) {
            throw new WifiRefuse('Saisis ton identifiant et ton mot de passe Wi-Fi.');
        }

        $limites = [
            'wifi-pg:'.$pg->id => self::ESSAIS_PAR_PG,
            'wifi-id:'.hash('sha256', mb_strtolower($identifiant)) => self::ESSAIS_PAR_IDENTIFIANT,
        ];
        foreach ($limites as $cle => $maximum) {
            if (RateLimiter::tooManyAttempts($cle, $maximum)) {
                throw new WifiRefuse('Trop d’essais. Réessaie dans '.(int) ceil(RateLimiter::availableIn($cle) / 60).' min.');
            }
        }
        foreach (array_keys($limites) as $cle) {
            RateLimiter::hit($cle, 900);
        }

        $reponse = $this->passerelle->appeler('verify', ['username' => $identifiant, 'password' => $motDePasse]);
        $nom = $reponse['username'] ?? null;
        if ($reponse['ok'] !== true || ! is_string($nom) || $nom === '' || mb_strlen($nom) > 253) {
            throw new WifiRefuse('Identifiant ou mot de passe Wi-Fi refusé.');
        }

        DB::transaction(function () use ($pg, $nom) {
            $ancien = WifiCompte::query()->where('identifiant', $nom)->where('pg_id', '!=', $pg->id)->first();
            if ($ancien) {
                $autre = Pg::find($ancien->pg_id);
                $ancien->delete();
                WifiAppareil::query()->where('pg_id', $ancien->pg_id)->delete();
                Historique::noter('wifi.compte_dissocie', $autre, ['identifiant' => $nom], $pg->id);
            }

            WifiCompte::query()->updateOrCreate(['pg_id' => $pg->id], ['identifiant' => $nom]);
            Historique::noter('wifi.compte_associe', $pg, ['identifiant' => $nom], $pg->id);
        });
    }

    public function dissocier(Pg $pg): void
    {
        $compte = $this->compteDe($pg);
        if (! $compte) {
            return;
        }

        DB::transaction(function () use ($pg, $compte) {
            $this->oublier($pg);
            Historique::noter('wifi.compte_dissocie', $pg, ['identifiant' => $compte->identifiant], $pg->id);
        });
    }

    /**
     * L'état de l'accès et les appareils vus ce mois-ci, ou null sans compte associé.
     *
     * @return ?array{etat: string, expire_le: ?Carbon, connexions: int, limite: ?int, recu: float, envoye: float, dernier_refus: ?Carbon, releve_le: ?Carbon, appareils: list<array{empreinte: string, mac: string, nom: ?string, connecte: bool, vu_le: ?Carbon}>}
     *
     * @throws PasserelleIndisponible
     */
    public function etat(Pg $pg): ?array
    {
        $compte = $this->compteDe($pg);
        if (! $compte) {
            return null;
        }

        // Au plus une lecture toutes les 30 secondes par compte.
        $releve = Cache::remember('wifi-compte:'.hash('sha256', $compte->identifiant), 30, fn () => $this->lire($compte->identifiant));

        $noms = WifiAppareil::query()->where('pg_id', $pg->id)->pluck('nom', 'empreinte');
        $releve['appareils'] = array_map(fn (array $a) => $a + ['nom' => $noms[$a['empreinte']] ?? null], $releve['appareils']);

        foreach (['expire_le', 'dernier_refus', 'releve_le'] as $cle) {
            $releve[$cle] = $this->instant($releve[$cle]);
        }
        foreach ($releve['appareils'] as &$appareil) {
            $appareil['vu_le'] = $this->instant($appareil['vu_le']);
        }

        return $releve;
    }

    /** Au-delà, un relevé des collecteurs est trop vieux pour être montré (minutes). */
    private const RELEVE_PERIME_APRES = 15;

    /**
     * Les totaux des collecteurs UniFi (appareils connectés, tous réseaux) et
     * routeur (débit Internet). On ne lit que des totaux : ni borne, ni appareil.
     *
     * @return array{appareils: ?int, reseaux: array<string, int>, recu_bps: ?float, envoye_bps: ?float, releve_le: ?Carbon}
     */
    public function mesures(): array
    {
        $mesures = ['appareils' => null, 'reseaux' => [], 'recu_bps' => null, 'envoye_bps' => null, 'releve_le' => null];

        $wifi = $this->releve('unifi.json');
        if ($wifi && is_numeric($wifi['devices'] ?? null)) {
            $mesures['appareils'] = (int) $wifi['devices'];
            $mesures['releve_le'] = $this->instant($wifi['observed_at']);
            foreach ((array) ($wifi['networks'] ?? []) as $reseau) {
                if (is_string($reseau['ssid'] ?? null) && is_numeric($reseau['devices'] ?? null)) {
                    $mesures['reseaux'][$reseau['ssid']] = (int) $reseau['devices'];
                }
            }
        }

        $routeur = $this->releve('router.json');
        $liens = is_array($routeur['links'] ?? null) ? $routeur['links'] : [];
        if ($liens !== []) {
            $mesures['recu_bps'] = (float) array_sum(array_column($liens, 'download_bps'));
            $mesures['envoye_bps'] = (float) array_sum(array_column($liens, 'upload_bps'));
            $mesures['releve_le'] ??= $this->instant($routeur['observed_at']);
        }

        return $mesures;
    }

    /**
     * Un relevé récent d'un collecteur, ou null (absent, illisible ou trop vieux).
     *
     * @return ?array<string, mixed>
     */
    private function releve(string $fichier): ?array
    {
        $chemin = rtrim((string) config('services.wifi.stats'), '/').'/'.$fichier;
        if (blank(config('services.wifi.stats')) || ! is_readable($chemin) || filesize($chemin) > 500_000) {
            return null;
        }

        $donnees = json_decode((string) file_get_contents($chemin), true);
        $le = $this->instant($donnees['observed_at'] ?? null);

        return $le && $le->gt(now()->subMinutes(self::RELEVE_PERIME_APRES)) ? $donnees : null;
    }

    /**
     * Les chiffres du réseau : des totaux, sans nom, sans borne.
     *
     * @return ?array{comptes: int, connexions: int, releve_le: ?Carbon} null si indisponible
     */
    public function reseau(): ?array
    {
        $chiffres = Cache::get('wifi-reseau');
        if ($chiffres === null) {
            try {
                $donnees = $this->passerelle->appeler('network')['data'] ?? null;
            } catch (PasserelleIndisponible) {
                return null;
            }
            // Un champ absent ne doit pas devenir un faux zéro.
            if (! is_numeric($donnees['users'] ?? null) || ! is_numeric($donnees['sessions'] ?? null)) {
                return null;
            }
            $chiffres = [
                'comptes' => (int) $donnees['users'],
                'connexions' => (int) $donnees['sessions'],
                'releve_le' => (string) ($donnees['observed_at'] ?? ''),
            ];
            Cache::put('wifi-reseau', $chiffres, 60);
        }

        $chiffres['releve_le'] = $this->instant($chiffres['releve_le']);

        return $chiffres;
    }

    /**
     * Donne un nom à un appareil du PG (nom vide = on l'oublie).
     *
     * @throws WifiRefuse|PasserelleIndisponible
     */
    public function nommer(Pg $pg, string $empreinte, string $nom): void
    {
        $nom = trim($nom);
        if (mb_strlen($nom) > self::NOM_APPAREIL_MAX) {
            throw new WifiRefuse('Ce nom est trop long ('.self::NOM_APPAREIL_MAX.' caractères au plus).');
        }
        if (! in_array($empreinte, array_column($this->etat($pg)['appareils'] ?? [], 'empreinte'), true)) {
            throw new WifiRefuse('Cet appareil n’est pas dans tes appareils récents.');
        }

        if ($nom === '') {
            WifiAppareil::query()->where('pg_id', $pg->id)->where('empreinte', $empreinte)->delete();

            return;
        }

        WifiAppareil::query()->updateOrCreate(['pg_id' => $pg->id, 'empreinte' => $empreinte], ['nom' => $nom]);
    }

    /** Efface tout ce qu'on sait du Wi-Fi d'un PG (dissociation, anonymisation). */
    public function oublier(Pg $pg): void
    {
        $compte = $this->compteDe($pg);
        if ($compte) {
            Cache::forget('wifi-compte:'.hash('sha256', $compte->identifiant));
            $compte->delete();
        }
        WifiAppareil::query()->where('pg_id', $pg->id)->delete();
    }

    /** @return ?array{identifiant: string, associe_le: ?string, noms_des_appareils: list<string>} */
    public function pourMesDonnees(Pg $pg): ?array
    {
        $compte = $this->compteDe($pg);

        return $compte ? [
            'identifiant' => $compte->identifiant,
            'associe_le' => $compte->updated_at?->toIso8601String(),
            'noms_des_appareils' => WifiAppareil::query()->where('pg_id', $pg->id)->orderBy('id')->pluck('nom')->all(),
        ] : null;
    }

    /**
     * Lit un compte sur la passerelle et n'en garde que ce qu'on affiche.
     * Les dates restent du texte UTC (mises en cache).
     *
     * @return array<string, mixed>
     */
    private function lire(string $identifiant): array
    {
        $maintenant = Horloge::local(now());
        $reponse = $this->passerelle->appeler('snapshot', [
            'username' => $identifiant,
            'from' => $maintenant->copy()->startOfMonth()->utc()->format('Y-m-d H:i:s'),
            'to' => $maintenant->copy()->addDay()->startOfDay()->utc()->format('Y-m-d H:i:s'),
        ]);

        $d = $reponse['data'] ?? null;
        if ($reponse['ok'] !== true || ! is_array($d) || ($d['username'] ?? null) !== $identifiant
            || ! is_array($d['account'] ?? null) || ! is_array($d['devices'] ?? null) || ! is_array($d['sessions'] ?? null)) {
            throw new PasserelleIndisponible('Relevé Wi-Fi incomplet.');
        }

        $connectes = [];
        foreach ($d['sessions'] as $session) {
            if (($session['state'] ?? null) === 'recent') {
                $connectes[(string) ($session['mac'] ?? '')] = true;
            }
        }

        $appareils = [];
        foreach (array_slice($d['devices'], 0, 100) as $appareil) {
            $mac = (string) ($appareil['mac'] ?? '');
            if ($mac === '') {
                continue;
            }
            $appareils[] = [
                'empreinte' => hash_hmac('sha256', strtolower($mac), (string) config('app.key')),
                'mac' => mb_substr($mac, 0, 32),
                'connecte' => isset($connectes[$mac]),
                'vu_le' => $appareil['last_seen'] ?? null,
            ];
        }

        return [
            'etat' => (string) ($d['account']['state'] ?? ''),
            'expire_le' => $d['account']['expires_at'] ?? null,
            'limite' => is_numeric($d['account']['limit'] ?? null) ? (int) $d['account']['limit'] : null,
            'connexions' => (int) ($d['recent_sessions'] ?? 0),
            'recu' => (float) ($d['totals']['received'] ?? 0),
            'envoye' => (float) ($d['totals']['sent'] ?? 0),
            'dernier_refus' => $d['last_reject'] ?? null,
            'releve_le' => $d['observed_at'] ?? null,
            'appareils' => $appareils,
        ];
    }

    private function instant(mixed $texte): ?Carbon
    {
        if (! is_string($texte) || ! preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $texte)) {
            return null;
        }

        return Carbon::createFromFormat('Y-m-d H:i:s', $texte, 'UTC');
    }
}
