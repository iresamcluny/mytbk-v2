<?php

namespace App\Domaines\Installation;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Reglages\Reglages;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Contrôle de l'installation d'un serveur (commande mytbk:verifier-installation).
 * Lecture seule : rien n'est écrit, ni en base ni sur le disque.
 * Chaque contrôle donne une ligne [niveau, quoi, détail] ; un contrôle qui
 * plante devient lui-même une ligne « erreur », les autres continuent.
 * Guide : docs/guides/ouvrir-le-site-en-production.md.
 */
class VerificationInstallation
{
    public const OK = 'ok';

    public const A_VOIR = 'à voir';

    public const ERREUR = 'ERREUR';

    /** Clé de cache écrite chaque minute par le cron (routes/console.php). */
    public const BATTEMENT_CRON = 'mytbk.installation.cron_vu_a';

    /** Au-delà, le cron est tenu pour arrêté (il passe chaque minute). */
    private const CRON_MUET_SECONDES = 300;

    /** Au-delà, une tâche en attente veut dire que le worker de la file est arrêté. */
    private const FILE_BLOQUEE_SECONDES = 600;

    /** Réglages qui fixent la taille d'un fichier envoyé (en Mo). */
    private const TAILLES_D_ENVOI = [
        'consos.image_taille_max_mo', 'justificatifs.taille_max_mo', 'amphis.pdf_taille_max_mo',
        'biaude.taille_max_mo', 'biaude.fichier_max_mo', 'annonces.taille_max_mo',
    ];

    /** @var list<array{0: string, 1: string, 2: string}> */
    private array $lignes = [];

    public function __construct(private Journal $journal) {}

    /**
     * @param  bool  $siteDeTest  vrai = site de test : APP_ENV, APP_DEBUG et les comptes de démo ne sont pas des erreurs
     * @return list<array{0: string, 1: string, 2: string}>
     */
    public function controler(bool $siteDeTest = false): array
    {
        $this->lignes = [];

        foreach ([
            fn () => $this->environnement($siteDeTest),
            fn () => $this->cles(),
            fn () => $this->adresseEtCookies(),
            fn () => $this->bases(),
            fn () => $this->soldes(),
            fn () => $this->comptesDeDemo($siteDeTest),
            fn () => $this->dossiers(),
            fn () => $this->mail(),
            fn () => $this->limitesDEnvoi(),
            fn () => $this->cron(),
            fn () => $this->file(),
            fn () => $this->journaux(),
        ] as $controle) {
            try {
                $controle();
            } catch (Throwable $erreur) {
                $this->noter(self::ERREUR, 'Contrôle impossible', class_basename($erreur).' : '.mb_substr($erreur->getMessage(), 0, 200));
            }
        }

        return $this->lignes;
    }

    /** @param list<array{0: string, 1: string, 2: string}> $lignes */
    public static function toutVaBien(array $lignes): bool
    {
        return ! in_array(self::ERREUR, array_column($lignes, 0), true);
    }

    private function noter(string $niveau, string $quoi, string $detail): void
    {
        $this->lignes[] = [$niveau, $quoi, $detail];
    }

    private function environnement(bool $siteDeTest): void
    {
        $env = app()->environment();
        if ($siteDeTest) {
            $this->noter($env === 'production' ? self::ERREUR : self::OK, 'APP_ENV', $env === 'production' ? 'production, alors que tu contrôles un site de test (--test)' : $env);
        } else {
            $this->noter($env === 'production' ? self::OK : self::ERREUR, 'APP_ENV', $env === 'production' ? 'production' : "$env : mettre APP_ENV=production (sans lui, rien n'interdit migrate:fresh ni les comptes de démo)");
        }

        $debug = (bool) config('app.debug');
        $this->noter($debug ? ($siteDeTest ? self::A_VOIR : self::ERREUR) : self::OK, 'APP_DEBUG', $debug ? 'true : une page d’erreur montrerait le code, la config et les requêtes. Mettre APP_DEBUG=false' : 'false');

        $this->noter(app()->configurationIsCached() ? self::OK : self::A_VOIR, 'Config en cache', app()->configurationIsCached() ? 'oui' : 'non : lancer « php artisan optimize » (site plus rapide)');
        $this->noter(app()->isDownForMaintenance() ? self::A_VOIR : self::OK, 'Maintenance', app()->isDownForMaintenance() ? 'le site est en maintenance (« php artisan up » pour rouvrir)' : 'site ouvert');
    }

    private function cles(): void
    {
        $this->noter(config('app.key') ? self::OK : self::ERREUR, 'APP_KEY', config('app.key') ? 'présente' : 'absente : « php artisan key:generate » (une seule fois, puis la sauvegarder)');

        $pin = (string) config('mytbk.pin_cle');
        $this->noter(strlen($pin) >= 32 ? self::OK : self::ERREUR, 'MYTBK_PIN_CLE', match (true) {
            $pin === '' => 'absente : aucun PIN serveur ne peut être créé ni vérifié (voir .env.example)',
            strlen($pin) < 32 => 'trop courte (moins de 32 caractères) : en générer une vraie avant que des PIN existent',
            default => 'présente',
        });

        $vapid = config('webpush.vapid.public_key') && config('webpush.vapid.private_key');
        $this->noter($vapid ? self::OK : self::A_VOIR, 'Clés VAPID', $vapid ? 'présentes' : 'absentes : notifications poussées éteintes (« php artisan webpush:vapid »)');
    }

    private function adresseEtCookies(): void
    {
        $url = (string) config('app.url');
        $https = str_starts_with($url, 'https://');
        $this->noter($https ? self::OK : self::ERREUR, 'APP_URL', $https ? $url : "$url : doit commencer par https:// (liens des mails, QR codes, retour de HelloAsso)");

        $proxies = (array) config('mytbk.proxies_de_confiance');
        $this->noter($proxies ? self::OK : self::A_VOIR, 'TRUSTED_PROXIES', $proxies
            ? implode(', ', $proxies)
            : 'vide : derrière un reverse proxy (IIS), le site croit être en http et voit tout le monde avec la même adresse IP (limites de connexion communes)');

        // Sans réglage, le cookie n'est « sécurisé » que si le site se sait en https (donc si le proxy est bien déclaré).
        $this->noter(config('session.secure') ? self::OK : self::A_VOIR, 'SESSION_SECURE_COOKIE', config('session.secure') ? 'true' : 'mettre SESSION_SECURE_COOKIE=true : le cookie de session ne part alors jamais en http, même si le proxy est mal déclaré');
    }

    private function bases(): void
    {
        foreach (Entite::cases() as $entite) {
            $connexion = DB::connection($entite->connexion());
            $connexion->getPdo();
            $tables = Schema::connection($entite->connexion())->hasTable('soldes') && Schema::connection($entite->connexion())->hasTable('mouvements');
            $this->noter($tables ? self::OK : self::ERREUR, "Base {$entite->libelle()}", $tables
                ? $connexion->getDatabaseName().' : joignable, tables de l’argent présentes'
                : $connexion->getDatabaseName().' : tables « soldes » / « mouvements » absentes, lancer « php artisan migrate --force »');
        }

        $memeBase = DB::connection(Entite::Asso->connexion())->getDatabaseName() === DB::connection(Entite::Mp->connexion())->getDatabaseName();
        // (Les tests sur sqlite en mémoire donnent le même nom « :memory: » à deux bases distinctes.)
        if ($memeBase && DB::connection()->getDriverName() !== 'sqlite') {
            $this->noter(self::ERREUR, 'Deux bases séparées', 'les comptes Asso et MP sont dans la même base : régler DB_MP_DATABASE');
        }

        $migrateur = app('migrator');
        if (! $migrateur->repositoryExists()) {
            $this->noter(self::ERREUR, 'Migrations', 'aucune migration jouée : « php artisan migrate --force »');

            return;
        }
        $attente = array_diff(array_keys($migrateur->getMigrationFiles(database_path('migrations'))), $migrateur->getRepository()->getRan());
        $this->noter($attente ? self::ERREUR : self::OK, 'Migrations', $attente ? count($attente).' en attente : « php artisan migrate --force »' : 'toutes jouées');
    }

    private function soldes(): void
    {
        foreach (Entite::cases() as $entite) {
            $ecarts = count($this->journal->ecarts($entite));
            $this->noter($ecarts ? self::ERREUR : self::OK, "Soldes = mouvements ({$entite->libelle()})", $ecarts ? "$ecarts écart(s) : « php artisan mytbk:verifier-soldes » donne le détail" : 'aucun écart');
        }
    }

    private function comptesDeDemo(bool $siteDeTest): void
    {
        $demos = Pg::where('email', 'like', '%@example.test')->where('etat', '!=', EtatCompte::Archive->value)->count();
        if ($siteDeTest) {
            $this->noter(self::OK, 'Comptes de démo', "$demos compte(s) @example.test (normal sur un site de test)");

            return;
        }
        $this->noter($demos ? self::ERREUR : self::OK, 'Comptes de démo', $demos
            ? "$demos compte(s) @example.test encore utilisables, au mot de passe connu de tous : les archiver dans admin/pg"
            : 'aucun compte @example.test utilisable');
    }

    private function dossiers(): void
    {
        $fermes = [];
        foreach (['storage/app/private', 'storage/framework/cache', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'bootstrap/cache'] as $dossier) {
            if (! is_dir(base_path($dossier)) || ! is_writable(base_path($dossier))) {
                $fermes[] = $dossier;
            }
        }
        $this->noter($fermes ? self::ERREUR : self::OK, 'Dossiers en écriture', $fermes ? implode(', ', $fermes).' : absent ou fermé à l’utilisateur qui lance cette commande' : 'storage et bootstrap/cache ouverts');

        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->noter(self::A_VOIR, 'Utilisateur', 'commande lancée en root : la relancer avec l’utilisateur du site (sudo -u www-data), sinon ce contrôle ne dit rien et les fichiers créés en root bloquent le site');
        }

        $build = is_file(public_path('build/manifest.json'));
        $this->noter($build ? self::OK : self::ERREUR, 'CSS et JavaScript', $build ? 'public/build présent' : 'public/build/manifest.json absent : « npm ci && npm run build »');
    }

    private function mail(): void
    {
        $mailer = (string) config('mail.default');
        $hote = (string) config("mail.mailers.$mailer.host");
        $expediteur = (string) config('mail.from.address');

        $soucis = [];
        if (in_array($mailer, ['log', 'array'], true)) {
            $soucis[] = "MAIL_MAILER=$mailer : aucun mail ne part";
        } elseif ($mailer === 'smtp' && in_array($hote, ['', 'mailpit', 'localhost', '127.0.0.1'], true)) {
            $soucis[] = "MAIL_HOST=$hote : c'est le réglage du poste de dev";
        }
        if ($expediteur === '' || str_ends_with($expediteur, '@example.test') || str_ends_with($expediteur, '@example.com')) {
            $soucis[] = "MAIL_FROM_ADDRESS=$expediteur : mettre la vraie adresse d'envoi";
        }
        $this->noter($soucis ? self::ERREUR : self::OK, 'Mail', $soucis ? implode(' ; ', $soucis).' (guide envoyer-des-mails.md)' : "$mailer, $hote, expéditeur $expediteur (réglé ; l'envoi lui-même se teste dans le guide envoyer-des-mails.md)");
    }

    private function limitesDEnvoi(): void
    {
        $besoin = 0;
        foreach (self::TAILLES_D_ENVOI as $cle) {
            $besoin = max($besoin, (int) Reglages::valeur($cle));
        }

        $envoi = self::enMo((string) ini_get('upload_max_filesize'));
        $formulaire = self::enMo((string) ini_get('post_max_size'));
        $suffisant = $envoi >= $besoin && ($formulaire === 0.0 || $formulaire > $besoin);

        $this->noter($suffisant ? self::OK : self::A_VOIR, 'Taille d’envoi PHP', sprintf(
            'upload_max_filesize=%s, post_max_size=%s ; le site accepte des fichiers jusqu’à %d Mo%s. Valeurs de PHP en ligne de commande : celles du site se lisent avec « php-fpm8.4 -i | grep -E "upload_max|post_max" », et nginx (client_max_body_size) et IIS doivent laisser passer autant',
            ini_get('upload_max_filesize'), ini_get('post_max_size'), $besoin,
            $suffisant ? '' : ' : trop bas, les photos et PDF seraient refusés sans message clair',
        ));
    }

    /** « 8M », « 1G », « 2048K » ou un nombre d'octets → Mo. */
    public static function enMo(string $valeur): float
    {
        $nombre = (float) $valeur;

        return match (strtoupper(substr(trim($valeur), -1))) {
            'G' => $nombre * 1024,
            'M' => $nombre,
            'K' => $nombre / 1024,
            default => $nombre / 1048576,
        };
    }

    private function cron(): void
    {
        $vu = Cache::get(self::BATTEMENT_CRON);
        $age = $vu ? now()->timestamp - (int) $vu : null;

        if ($age === null) {
            $this->noter(self::ERREUR, 'Cron (tâches planifiées)', 'jamais passé : installer la ligne « * * * * * php artisan schedule:run » (deploiement/mytbk-cron). Sans lui : pas de blocage des négatifs, pas de relecture des paiements HelloAsso, pas de purge');
        } elseif ($age > self::CRON_MUET_SECONDES) {
            $this->noter(self::ERREUR, 'Cron (tâches planifiées)', 'arrêté : dernier passage il y a '.intdiv($age, 60).' min');
        } else {
            $this->noter(self::OK, 'Cron (tâches planifiées)', 'vivant (dernier passage il y a moins de '.(intdiv($age, 60) + 1).' min)');
        }
    }

    private function file(): void
    {
        $connexion = (string) config('queue.default');
        if ($connexion !== 'database') {
            $this->noter($connexion === 'sync' ? self::A_VOIR : self::OK, 'File d’attente', "QUEUE_CONNECTION=$connexion : ".($connexion === 'sync' ? 'les mails partent pendant la requête (page lente, erreur visible si le relais est en panne). Mettre « database » et lancer le worker' : 'non contrôlée par cette commande'));

            return;
        }

        $table = (string) config('queue.connections.database.table', 'jobs');
        $limite = now()->timestamp - self::FILE_BLOQUEE_SECONDES;
        $enRetard = DB::table($table)->whereNull('reserved_at')->where('available_at', '<', $limite)->count();
        $enAttente = DB::table($table)->count();
        $this->noter($enRetard ? self::ERREUR : self::OK, 'File d’attente', $enRetard
            ? "$enRetard tâche(s) attendent depuis plus de 10 min : le worker est arrêté (« systemctl status mytbk-file »). Mails et notifications ne partent plus"
            : "$enAttente tâche(s) en attente, aucune en retard");

        $ratees = DB::table((string) config('queue.failed.table', 'failed_jobs'))->where('failed_at', '>=', now()->subDay())->count();
        $this->noter($ratees ? self::A_VOIR : self::OK, 'Envois ratés (24 h)', $ratees ? "$ratees : « php artisan queue:failed » donne le détail" : 'aucun');
    }

    private function journaux(): void
    {
        $canaux = (array) config('logging.channels.stack.channels');
        $tourne = config('logging.default') !== 'stack' || ! in_array('single', $canaux, true);
        $this->noter($tourne ? self::OK : self::A_VOIR, 'Journaux', $tourne ? 'un fichier par jour, les anciens sont effacés' : 'LOG_STACK=single : un seul fichier qui grossit sans fin. Mettre LOG_STACK=daily');

        $niveau = (string) config('logging.channels.'.($canaux[0] ?? 'single').'.level');
        if ($niveau === 'debug') {
            $this->noter(self::A_VOIR, 'Niveau des journaux', 'LOG_LEVEL=debug : mettre LOG_LEVEL=info sur un serveur');
        }
    }
}
