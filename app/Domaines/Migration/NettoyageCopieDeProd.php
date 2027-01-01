<?php

namespace App\Domaines\Migration;

use App\Domaines\Historique\Historique;
use App\Domaines\Reglages\Reglages;
use App\Domaines\Reglages\ReglagesEnMemoire;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * À faire sur le SITE DE TEST juste après y avoir chargé une copie des bases de
 * la prod : le test ne doit ni écrire à de vraies personnes, ni encaisser, ni
 * reprendre les envois ou les connexions de la prod. Jamais en prod.
 * Guide : docs/guides/copier-la-prod-sur-le-test.md.
 */
class NettoyageCopieDeProd
{
    /** Envois en attente, connexions, jetons et appareils : tout ce qui n'a de sens que sur la prod. */
    public const TABLES_VIDEES = [
        'jobs', 'job_batches', 'failed_jobs', 'sessions', 'cache', 'cache_locks', 'password_reset_tokens',
        'changements_email', 'push_subscriptions', 'wifi_appareils', 'wifi_comptes',
    ];

    /** Transports qui n'envoient rien à personne. */
    private const MAILS_ETEINTS = ['log', 'array'];

    /** @return list<string> ce qui a été fait, une ligne par point */
    public function nettoyer(): array
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Ce nettoyage ne se lance jamais en prod : il déconnecte tout le monde et efface les PIN.');
        }
        if (! in_array(config('mail.default'), self::MAILS_ETEINTS, true)) {
            throw new RuntimeException('Les mails partent encore (MAIL_MAILER='.config('mail.default').'). Mets MAIL_MAILER=log dans le .env, puis « php artisan config:clear ».');
        }

        $fait = [];

        foreach (self::TABLES_VIDEES as $table) {
            $nombre = DB::table($table)->delete();
            if ($nombre > 0) {
                $fait[] = "$table : $nombre ligne(s) effacée(s)";
            }
        }

        // Les PIN sont chiffrés avec la clé de la prod : inutilisables ici. Sans date, chacun en refait un tout de suite.
        $pins = DB::table('pg')->whereNotNull('pin_hmac')->count();
        DB::table('pg')->update(['pin_hmac' => null, 'pin_longueur' => null, 'pin_genere_le' => null, 'remember_token' => null]);
        $fait[] = "$pins PIN serveur effacé(s) (à refaire dans « Mon PIN serveur »)";

        // HelloAsso : ni l'organisation ni les secrets de la prod, et paiement en ligne éteint.
        DB::table('reglages')->where('cle', 'like', 'helloasso.%')->delete();
        app(ReglagesEnMemoire::class)->oublier();
        Reglages::definir('rechargement.helloasso_actif', 0, null);
        Reglages::definir('rechargement.qr_caisse_actif', 0, null);
        $fait[] = 'Rechargement HelloAsso et QR code en caisse éteints, réglages HelloAsso de la prod effacés';

        Historique::noter('test.copie_de_prod_nettoyee');

        return $fait;
    }
}
