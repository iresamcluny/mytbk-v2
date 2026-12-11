<?php

namespace App\Domaines\Rgpd;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Historique\Historique;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * La charte que chaque PG accepte à sa première connexion, puis à chaque
 * nouvelle version (§ 2.7). Son texte est dans
 * resources/views/ecrans/rgpd/textes/charte.blade.php.
 *
 * Changer le texte de la charte = changer VERSION dans la même PR : tous les
 * PG devront l'accepter de nouveau à leur prochaine visite. Corriger une
 * faute de frappe ne demande pas de nouvelle version.
 *
 * Sans acceptation, le site reste fermé (middleware CharteAcceptee), mais la
 * caisse continue de servir le PG : on ne bloque pas un bar pour ça.
 */
class Charte
{
    public const VERSION = '2026-12';

    public function aAccepte(Pg $pg): bool
    {
        return DB::table('acceptations_charte')
            ->where('pg_id', $pg->id)
            ->where('version', self::VERSION)
            ->exists();
    }

    public function accepter(Pg $pg): void
    {
        if ($this->aAccepte($pg)) {
            return;
        }

        DB::table('acceptations_charte')->insert([
            'pg_id' => $pg->id,
            'version' => self::VERSION,
            'acceptee_le' => now(),
        ]);

        Historique::noter('charte.acceptee', $pg, ['version' => self::VERSION], $pg->id);
    }

    /** Date à laquelle le PG a accepté la version en cours, ou null. */
    public function accepteeLe(Pg $pg): ?Carbon
    {
        $date = DB::table('acceptations_charte')
            ->where('pg_id', $pg->id)
            ->where('version', self::VERSION)
            ->value('acceptee_le');

        return $date ? Carbon::parse($date) : null;
    }
}
