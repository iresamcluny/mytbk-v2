<?php

namespace Tests\Feature\Annuaire;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\GestionComptes;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Annuaire\SansAlcool;
use App\Domaines\Annuaire\SansAlcoolRefuse;
use App\Domaines\Droits\Permission;
use App\Domaines\Historique\Historique;
use App\Livewire\Mytbk\MonCompte;
use App\Livewire\SansAlcool\Imposer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * « Sans alcool » encadré : durée, personne de confiance, imposé par un rôle (§ 2.6).
 */
class SansAlcoolTest extends TestCase
{
    use RefreshDatabase;

    private function sansAlcool(): SansAlcool
    {
        return app(SansAlcool::class);
    }

    public function test_le_pg_choisit_une_duree_et_une_personne_de_confiance(): void
    {
        $pg = Pg::factory()->create();
        $ami = Pg::factory()->create();

        Livewire::actingAs($pg)->test(MonCompte::class)
            ->set('dureeJours', 30)->call('choisirConfiance', $ami->id)->call('passerSansAlcool');

        $pg = $pg->fresh();
        $this->assertFalse($pg->avec_alcool);
        $this->assertSame($ami->id, $pg->personne_confiance_id);
        $this->assertNull($pg->sans_alcool_impose_par_id);
        $this->assertTrue($pg->sans_alcool_jusqu_au->isSameDay(now()->addDays(30)));
        $this->assertSame('compte.sans_alcool_volontaire', Historique::de($pg)->first()->action);
    }

    public function test_la_duree_doit_respecter_les_bornes_des_reglages(): void
    {
        $pg = Pg::factory()->create();

        Livewire::actingAs($pg)->test(MonCompte::class)->set('dureeJours', 100000)->call('passerSansAlcool');

        $this->assertTrue($pg->fresh()->avec_alcool);
    }

    public function test_on_ne_peut_pas_etre_sa_propre_personne_de_confiance(): void
    {
        $pg = Pg::factory()->create();

        $this->expectException(SansAlcoolRefuse::class);
        $this->sansAlcool()->passerSoiMeme($pg, 30, $pg);
    }

    public function test_une_personne_de_confiance_inactive_est_refusee(): void
    {
        $pg = Pg::factory()->create();
        $bloque = Pg::factory()->etat(EtatCompte::Desactive)->create();

        $this->expectException(SansAlcoolRefuse::class);
        $this->sansAlcool()->passerSoiMeme($pg, 30, $bloque);
    }

    public function test_le_pg_ne_peut_pas_lever_son_sans_alcool(): void
    {
        $pg = Pg::factory()->create();
        $this->sansAlcool()->passerSoiMeme($pg, 30, null);

        $this->assertFalse($this->sansAlcool()->peutLever($pg->fresh(), $pg->fresh()));
        $this->expectException(SansAlcoolRefuse::class);
        $this->sansAlcool()->lever($pg->fresh(), $pg->fresh());
    }

    public function test_la_personne_de_confiance_peut_lever_avant_la_fin(): void
    {
        $pg = Pg::factory()->create();
        $ami = Pg::factory()->create();
        $this->sansAlcool()->passerSoiMeme($pg, 30, $ami);

        Livewire::actingAs($ami)->test(MonCompte::class)->assertSee($pg->nomAffiche())->call('leverPour', $pg->id);

        $pg = $pg->fresh();
        $this->assertTrue($pg->avec_alcool);
        $this->assertNull($pg->sans_alcool_jusqu_au);
        $this->assertNull($pg->personne_confiance_id);
        $ligne = Historique::de($pg)->first();
        $this->assertSame('compte.sans_alcool_leve', $ligne->action);
        $this->assertSame($ami->id, $ligne->auteur_pg_id);
    }

    public function test_un_autre_pg_ne_peut_pas_lever(): void
    {
        $pg = Pg::factory()->create();
        $ami = Pg::factory()->create();
        $inconnu = Pg::factory()->create();
        $this->sansAlcool()->passerSoiMeme($pg, 30, $ami);

        Livewire::actingAs($inconnu)->test(MonCompte::class)->call('leverPour', $pg->id);

        $this->assertFalse($pg->fresh()->avec_alcool);
    }

    public function test_un_admin_peut_toujours_lever(): void
    {
        $pg = Pg::factory()->create();
        $ami = Pg::factory()->create();
        $admin = $this->adminIresam();
        $this->sansAlcool()->passerSoiMeme($pg, 30, $ami);

        $this->sansAlcool()->lever($pg->fresh(), $admin);

        $this->assertTrue($pg->fresh()->avec_alcool);
    }

    public function test_un_admin_lève_aussi_depuis_la_fiche_avec_un_motif_et_efface_l_encadrement(): void
    {
        $pg = Pg::factory()->create();
        $ami = Pg::factory()->create();
        $admin = $this->adminIresam();
        $this->sansAlcool()->passerSoiMeme($pg, 30, $ami);

        app(GestionComptes::class)->definirDroitAlcool($pg->fresh(), true, 'Demande du PG', $admin->id);

        $pg = $pg->fresh();
        $this->assertTrue($pg->avec_alcool);
        $this->assertNull($pg->personne_confiance_id);
        $this->assertNull($pg->sans_alcool_jusqu_au);
    }

    public function test_un_admin_ne_leve_pas_son_propre_sans_alcool(): void
    {
        $admin = $this->adminIresam();
        app(GestionComptes::class)->definirDroitAlcool($admin, false, 'Pour moi', $admin->id);

        $this->expectException(\InvalidArgumentException::class);
        app(GestionComptes::class)->definirDroitAlcool($admin->fresh(), true, 'Je me libère', $admin->id);
    }

    public function test_un_admin_ne_leve_pas_son_sans_alcool_avec_la_methode_de_levee(): void
    {
        $admin = $this->adminIresam();
        $this->sansAlcool()->passerSoiMeme($admin, 30, null);

        $this->assertFalse($this->sansAlcool()->peutLever($admin->fresh(), $admin->fresh()));
    }

    public function test_un_role_peut_imposer_et_le_pg_ne_peut_pas_l_enlever(): void
    {
        $surveillant = Pg::factory()->create();
        $this->donnerRole($surveillant, [Permission::ImposerSansAlcool]);
        $pg = Pg::factory()->create();
        $ami = Pg::factory()->create();

        Livewire::actingAs($surveillant)->test(Imposer::class)
            ->call('choisirCible', $pg->id)->set('dureeJours', 14)->call('choisirConfiance', $ami->id)->call('imposer');

        $pg = $pg->fresh();
        $this->assertFalse($pg->avec_alcool);
        $this->assertSame($surveillant->id, $pg->sans_alcool_impose_par_id);
        $this->assertSame($ami->id, $pg->personne_confiance_id);
        $this->assertSame('compte.sans_alcool_impose', Historique::de($pg)->first()->action);

        // Le PG concerné n'a aucun moyen de l'enlever.
        $this->assertFalse($this->sansAlcool()->peutLever($pg, $pg));
        // Le surveillant et la personne de confiance, si.
        $this->assertTrue($this->sansAlcool()->peutLever($surveillant, $pg));
        $this->assertTrue($this->sansAlcool()->peutLever($ami, $pg));
    }

    public function test_un_pg_sans_la_permission_ne_peut_pas_imposer(): void
    {
        $pg = Pg::factory()->create();
        $autre = Pg::factory()->create();

        $this->actingAs($autre)->get(route('sans-alcool'))->assertForbidden();

        $this->expectException(SansAlcoolRefuse::class);
        $this->sansAlcool()->imposer($pg, $autre, 14, null);
    }

    public function test_on_ne_s_impose_pas_a_soi_meme(): void
    {
        $surveillant = Pg::factory()->create();
        $this->donnerRole($surveillant, [Permission::ImposerSansAlcool]);

        $this->expectException(SansAlcoolRefuse::class);
        $this->sansAlcool()->imposer($surveillant, $surveillant, 14, null);
    }

    public function test_le_detenteur_de_la_permission_leve_un_sans_alcool_impose(): void
    {
        $surveillant = Pg::factory()->create();
        $this->donnerRole($surveillant, [Permission::ImposerSansAlcool]);
        $pg = Pg::factory()->create();
        $this->sansAlcool()->imposer($pg, $surveillant, 14, null);

        Livewire::actingAs($surveillant)->test(Imposer::class)->assertSee($pg->nomAffiche())->call('lever', $pg->id);

        $this->assertTrue($pg->fresh()->avec_alcool);
    }

    public function test_le_detenteur_de_la_permission_ne_leve_pas_un_sans_alcool_volontaire_d_un_autre(): void
    {
        $surveillant = Pg::factory()->create();
        $this->donnerRole($surveillant, [Permission::ImposerSansAlcool]);
        $pg = Pg::factory()->create();
        $this->sansAlcool()->passerSoiMeme($pg, 30, null);

        $this->assertFalse($this->sansAlcool()->peutLever($surveillant, $pg->fresh()));
    }

    public function test_la_permission_est_delegable_par_un_chef(): void
    {
        $this->assertTrue(Permission::ImposerSansAlcool->delegable());
    }

    public function test_la_fin_de_la_duree_remet_avec_alcool(): void
    {
        $fini = Pg::factory()->create();
        $encore = Pg::factory()->create();
        $this->sansAlcool()->passerSoiMeme($fini, 30, null);
        $this->sansAlcool()->passerSoiMeme($encore, 30, null);
        $fini->update(['sans_alcool_jusqu_au' => now()->subMinute()]);

        $this->artisan('mytbk:lever-sans-alcool-termines')->assertSuccessful();

        $this->assertTrue($fini->fresh()->avec_alcool);
        $this->assertFalse($encore->fresh()->avec_alcool);
        $this->assertSame('compte.sans_alcool_termine', Historique::de($fini)->first()->action);
    }

    public function test_un_sans_alcool_regle_a_la_main_sans_date_ne_se_termine_pas(): void
    {
        $pg = Pg::factory()->create(['avec_alcool' => false]);

        $this->artisan('mytbk:lever-sans-alcool-termines')->assertSuccessful();

        $this->assertFalse($pg->fresh()->avec_alcool);
    }
}
