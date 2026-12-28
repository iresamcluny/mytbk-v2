<?php

namespace Tests\Feature\Rgpd;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Reglages\Reglages;
use App\Domaines\Rgpd\PurgeDonnees;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Durées de conservation : IP de l'historique, fichiers d'import, liens expirés.
 */
class PurgeDonneesTest extends TestCase
{
    use RefreshDatabase;

    private function ligneHistorique(string $action, string $ip, $quand): int
    {
        return DB::table('historique')->insertGetId(['action' => $action, 'ip' => $ip, 'created_at' => $quand]);
    }

    private function import(Pg $auteur, $quand): int
    {
        return DB::table('imports_comptes')->insertGetId([
            'auteur_pg_id' => $auteur->id, 'nom_fichier' => 'x.csv', 'empreinte_fichier' => hash('sha256', (string) $quand),
            'contenu_fichier' => 'nom;mail', 'nombre_comptes' => 1, 'created_at' => $quand, 'updated_at' => $quand,
        ]);
    }

    public function test_les_ip_trop_anciennes_sont_effacees_mais_la_ligne_reste(): void
    {
        $vieille = $this->ligneHistorique('vieux', '203.0.113.1', now()->subMonths(13));
        $recente = $this->ligneHistorique('recent', '203.0.113.2', now()->subMonths(11));

        $resultat = app(PurgeDonnees::class)->purger();

        $this->assertSame(1, $resultat['ip']);
        $this->assertNull(DB::table('historique')->where('id', $vieille)->value('ip'));
        $this->assertSame('vieux', DB::table('historique')->where('id', $vieille)->value('action'));
        $this->assertSame('203.0.113.2', DB::table('historique')->where('id', $recente)->value('ip'));
    }

    public function test_la_duree_des_ip_est_un_reglage(): void
    {
        $id = $this->ligneHistorique('a', '203.0.113.3', now()->subMonths(3));
        Reglages::definir('rgpd.ip_conservation_mois', 2, null);

        app(PurgeDonnees::class)->purger();

        $this->assertNull(DB::table('historique')->where('id', $id)->value('ip'));
    }

    public function test_le_fichier_d_un_vieil_import_est_vide_mais_le_lot_reste(): void
    {
        $auteur = Pg::factory()->create();
        $vieux = $this->import($auteur, now()->subDays(91));
        $recent = $this->import($auteur, now()->subDays(10));

        $resultat = app(PurgeDonnees::class)->purger();

        $this->assertSame(1, $resultat['imports']);
        $this->assertSame('', DB::table('imports_comptes')->where('id', $vieux)->value('contenu_fichier'));
        $this->assertSame('x.csv', DB::table('imports_comptes')->where('id', $vieux)->value('nom_fichier'));
        $this->assertSame('nom;mail', DB::table('imports_comptes')->where('id', $recent)->value('contenu_fichier'));
    }

    public function test_les_liens_de_mot_de_passe_expires_sont_supprimes(): void
    {
        DB::table('password_reset_tokens')->insert([
            ['email' => 'vieux@example.test', 'token' => 'a', 'created_at' => now()->subDays(3)],
            ['email' => 'frais@example.test', 'token' => 'b', 'created_at' => now()->subHour()],
        ]);

        $resultat = app(PurgeDonnees::class)->purger();

        $this->assertSame(1, $resultat['liens']);
        $this->assertSame(['frais@example.test'], DB::table('password_reset_tokens')->pluck('email')->all());
    }

    public function test_une_demande_de_changement_d_adresse_expiree_est_supprimee(): void
    {
        $expiree = Pg::factory()->create();
        $enCours = Pg::factory()->create();
        DB::table('changements_email')->insert([
            ['pg_id' => $expiree->id, 'nouvel_email' => 'vieux@example.test', 'jeton_hash' => str_repeat('a', 64), 'expire_le' => now()->subMinute(), 'created_at' => now(), 'updated_at' => now()],
            ['pg_id' => $enCours->id, 'nouvel_email' => 'neuf@example.test', 'jeton_hash' => str_repeat('b', 64), 'expire_le' => now()->addMinutes(30), 'created_at' => now(), 'updated_at' => now()],
        ]);

        $resultat = app(PurgeDonnees::class)->purger();

        $this->assertSame(1, $resultat['liens']);
        $this->assertSame(['neuf@example.test'], DB::table('changements_email')->pluck('nouvel_email')->all());
    }

    public function test_la_purge_ne_touche_ni_au_journal_comptable_ni_a_l_identite(): void
    {
        $pg = Pg::factory()->create(['email' => 'garde@example.test']);
        $this->ligneHistorique('vieux', '203.0.113.1', now()->subYears(3));

        app(PurgeDonnees::class)->purger();

        $this->assertSame('garde@example.test', $pg->fresh()->email);
        $this->assertDatabaseHas('historique', ['action' => 'vieux']);
    }

    public function test_la_commande_tourne_et_note_ce_qu_elle_a_efface(): void
    {
        $this->ligneHistorique('vieux', '203.0.113.1', now()->subMonths(14));

        $this->artisan('mytbk:purger-donnees')->expectsOutputToContain('1 adresse(s) IP effacée(s)')->assertSuccessful();

        $this->assertDatabaseHas('historique', ['action' => 'rgpd.purge']);
    }

    public function test_la_commande_est_planifiee(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('mytbk:purger-donnees')->assertSuccessful();
    }

    public function test_une_purge_sans_rien_a_effacer_n_ajoute_pas_de_ligne_d_historique(): void
    {
        app(PurgeDonnees::class)->purger();

        $this->assertDatabaseMissing('historique', ['action' => 'rgpd.purge']);
    }

    public function test_les_lignes_expirees_du_cache_partent_les_autres_restent(): void
    {
        DB::table('cache')->insert([
            ['key' => 'vieille', 'value' => 'i:0;', 'expiration' => now()->subHour()->getTimestamp()],
            ['key' => 'valable', 'value' => 'i:0;', 'expiration' => now()->addHour()->getTimestamp()],
        ]);

        app(PurgeDonnees::class)->purger();

        $this->assertSame(['valable'], DB::table('cache')->whereIn('key', ['vieille', 'valable'])->pluck('key')->all());
    }
}
