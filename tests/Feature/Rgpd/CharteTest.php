<?php

namespace Tests\Feature\Rgpd;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Rgpd\Charte;
use App\Livewire\Rgpd\AccepterCharte;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * La charte à accepter à la première connexion, puis à chaque nouvelle version (§ 2.7).
 */
class CharteTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_pg_qui_n_a_pas_accepte_la_charte_est_renvoye_dessus(): void
    {
        $pg = Pg::factory()->sansCharte()->create();

        $this->actingAs($pg)->get('/accueil')->assertRedirect(route('charte.accepter'));
        $this->actingAs($pg)->get('/settings/donnees')->assertRedirect(route('charte.accepter'));
        $this->actingAs($pg)->get(route('charte.accepter'))->assertOk()->assertSee('J’ai lu et j’accepte', false);
    }

    public function test_accepter_garde_la_version_la_date_et_le_compte_puis_ouvre_le_site(): void
    {
        $pg = Pg::factory()->sansCharte()->create();

        Livewire::actingAs($pg)->test(AccepterCharte::class)->call('accepter')->assertRedirect(route('accueil'));

        $ligne = DB::table('acceptations_charte')->where('pg_id', $pg->id)->first();
        $this->assertSame(Charte::VERSION, $ligne->version);
        $this->assertNotNull($ligne->acceptee_le);
        $this->assertTrue(DB::table('historique')->where('action', 'charte.acceptee')->where('sujet_id', $pg->id)->exists());

        $this->actingAs($pg)->get('/accueil')->assertOk();
    }

    public function test_accepter_deux_fois_ne_cree_qu_une_ligne(): void
    {
        $pg = Pg::factory()->sansCharte()->create();
        $charte = app(Charte::class);

        $charte->accepter($pg);
        $charte->accepter($pg);

        $this->assertSame(1, DB::table('acceptations_charte')->where('pg_id', $pg->id)->count());
    }

    public function test_une_nouvelle_version_de_la_charte_est_a_accepter_de_nouveau(): void
    {
        $pg = Pg::factory()->sansCharte()->create();
        DB::table('acceptations_charte')->insert(['pg_id' => $pg->id, 'version' => '2020-01', 'acceptee_le' => now()]);

        $this->actingAs($pg)->get('/accueil')->assertRedirect(route('charte.accepter'));
        $this->actingAs($pg)->get(route('charte.accepter'))->assertSee('La charte a changé');
    }

    public function test_la_charte_et_les_pages_legales_se_lisent_sans_compte(): void
    {
        $this->get('/charte')->assertOk()->assertSee('Ton compte');
        $this->get('/confidentialite')->assertOk();
        $this->get('/mentions-legales')->assertOk();
    }

    public function test_la_caisse_du_bar_n_est_pas_bloquee_par_la_charte(): void
    {
        // La caisse n'a pas de PG connecté : la charte ne la concerne pas.
        $this->get('/caisse/enregistrer')->assertOk();
    }

    public function test_la_page_de_connexion_montre_les_liens_legaux(): void
    {
        $this->get('/login')->assertOk()->assertSee('data-test="liens-legaux"', false)->assertSee('Confidentialité');
    }

    public function test_les_faux_comptes_du_seeder_doivent_accepter_la_charte(): void
    {
        $this->seed(DatabaseSeeder::class);
        $pg = Pg::where('email', 'zident.bb@example.test')->firstOrFail();

        $this->actingAs($pg)->get('/accueil')->assertRedirect(route('charte.accepter'));
    }
}
