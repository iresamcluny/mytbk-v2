<?php

namespace App\Domaines\Rgpd;

use App\Domaines\Amphis\DepotsPdf;
use App\Domaines\Annonces\Annonces;
use App\Domaines\Historique\Historique;
use App\Domaines\Reglages\Reglages;
use App\Domaines\Sondages\Sondages;
use App\Domaines\Usage\Usage;
use Illuminate\Support\Facades\DB;

/**
 * Durées de conservation (§ 2.7) : efface chaque nuit ce qui n'a plus de
 * raison d'être gardé. Les durées sont des réglages (rgpd.*).
 *
 * - Adresses IP de l'historique : utiles pour enquêter sur un abus, pas
 *   au-delà de rgpd.ip_conservation_mois. La ligne d'historique reste, sans
 *   l'IP. C'est la seule écriture permise dans l'historique, qui sinon ne
 *   se modifie jamais : elle passe donc par DB::table et pas par le modèle.
 * - Fichiers d'import de comptes (noms, mails de toute une promo) et de
 *   buquages harpag's (buque et fam's de chaque PG) : gardés
 *   rgpd.import_conservation_jours pour vérifier ou annuler un import, puis
 *   vidés. Le lot, son empreinte et ses mouvements restent.
 * - Notifications lues depuis plus de 30 jours.
 * - Liens « mot de passe oublié » expirés, et demandes de changement d'adresse
 *   mail restées sans confirmation après la durée de leur lien.
 * - PDF des présentations d'amphi, une semaine (réglable) après la plage.
 * - Sondages clos depuis sondages.conservation_mois : on efface « qui a voté »
 *   et le lien PG-bulletin ; les totaux restent.
 * - Annonces importantes terminées ou retirées depuis annonces.conservation_mois :
 *   on efface « qui a cliqué J'ai lu » ; l'annonce reste.
 *
 * Ne touche JAMAIS au journal comptable ni à l'identité des PG : anonymiser
 * un compte se fait à la main (DonneesPersonnelles::anonymiser).
 */
class PurgeDonnees
{
    /** @return array{ip: int, imports: int, notifications: int, liens: int, sondages: int, amphis: int, annonces: int, usage: int} ce qui a été effacé */
    public function purger(): array
    {
        $limiteIp = now()->subMonths((int) Reglages::valeur('rgpd.ip_conservation_mois'));
        $limiteImports = now()->subDays((int) Reglages::valeur('rgpd.import_conservation_jours'));
        $limiteLiens = now()->subMinutes((int) config('auth.passwords.users.expire', 1440));

        $resultat = [
            'ip' => DB::table('historique')->whereNotNull('ip')->where('created_at', '<', $limiteIp)->update(['ip' => null]),
            'imports' => DB::table('imports_comptes')->where('contenu_fichier', '!=', '')->where('created_at', '<', $limiteImports)
                ->update(['contenu_fichier' => ''])
                + DB::table('lots_buquage')->where('contenu_fichier', '!=', '')->where('created_at', '<', $limiteImports)
                    ->update(['contenu_fichier' => '']),
            'notifications' => DB::table('notifications')->whereNotNull('read_at')->where('read_at', '<', now()->subDays(30))->delete(),
            // Avec eux, les demandes de changement d'adresse dont le lien a expiré (elles gardent la nouvelle adresse).
            'liens' => DB::table('password_reset_tokens')->where('created_at', '<', $limiteLiens)->delete()
                + DB::table('changements_email')->where('expire_le', '<', now())->delete(),
            // PDF des présentations d'amphi : amphis.pdf_conservation_jours après la fin de la plage (la ligne de la réservation reste).
            'amphis' => app(DepotsPdf::class)->purger(),
            'sondages' => app(Sondages::class)->purgerLesAnciens(),
            'annonces' => app(Annonces::class)->purgerLesAnciennes(),
            'usage' => app(Usage::class)->purger(),
        ];

        // Entretien, sans donnée sur personne : Laravel n'efface une ligne expirée du cache que si on la relit.
        DB::table('cache')->where('expiration', '<', now()->getTimestamp())->delete();

        if (array_sum($resultat) > 0) {
            Historique::noter('rgpd.purge', null, $resultat);
        }

        return $resultat;
    }
}
