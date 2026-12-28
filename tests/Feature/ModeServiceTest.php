<?php

namespace Tests\Feature;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Permission;
use App\Domaines\Droits\Role;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Mode PG / mode service (§ 2.2).
 */
class ModeServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_passer_en_mode_service_puis_revenir(): void
    {
        $pg = Pg::factory()->create();
        $role = $this->donnerRole($pg, [Permission::Buquer]);
        $appartenance = MembreRole::where('pg_id', $pg->id)->first();

        $this->actingAs($pg)->post('/mode/service', ['membre_role_id' => $appartenance->id])->assertRedirect(route('service.tableau'));
        $this->get('/service')->assertOk()->assertSee($role->nom);

        $this->post('/mode/pg')->assertRedirect(route('accueil'));
        $this->get('/service')->assertRedirect(route('accueil'));
    }

    public function test_l_accueil_propose_chaque_role_en_une_ligne_cliquable(): void
    {
        $pg = Pg::factory()->create();
        $role = $this->donnerRole($pg, [Permission::Buquer]);

        $this->actingAs($pg)->get(route('accueil'))->assertOk()
            ->assertSeeHtml('data-test="passer-en-service"')
            ->assertSee($role->nom)
            ->assertDontSee('Passer en mode service');
    }

    public function test_le_nom_d_un_role_avec_apostrophe_s_affiche_une_seule_fois_echappe(): void
    {
        $pg = Pg::factory()->create();
        $role = $this->donnerRole($pg, [Permission::Buquer]);
        $role->update(['nom' => "Harpag's HA"]);
        $this->actingAs($pg)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $pg->id)->value('id')]);

        $this->get('/service')->assertOk()->assertDontSee('&amp;#039;', false)->assertDontSee('carte bleue, trésorerie, stats', false)->assertSee('Mode service · ', false)->assertSee('Harpag&#039;s HA', false);
    }

    public function test_le_seeder_donne_au_role_harpags_ha_tous_ses_outils(): void
    {
        $this->seed(DatabaseSeeder::class);

        $role = Role::where('nom', "Harpag's HA")->firstOrFail();
        $permissions = $role->niveaux()->get()->flatMap(fn ($n) => $n->permissions)->unique();
        foreach ([Permission::ValiderListesHarpags, Permission::BuquerPourUnService, Permission::VoirNegatss, Permission::VerifierJustificatifs, Permission::ExporterCompta, Permission::SuivreLesBars, Permission::DeclarerDepenseCb, Permission::GererCarteBleue] as $p) {
            $this->assertContains($p->value, $permissions->all());
        }
    }

    public function test_le_seeder_donne_des_adresses_fixes_aux_chefs_des_roles_harpags_et_tresorerie(): void
    {
        $this->seed(DatabaseSeeder::class);

        $attendus = [
            'harpags.ha@example.test' => Permission::ValiderListesHarpags,
            'tresorier.asso@example.test' => Permission::Tresorerie,
            'tresorier.mp@example.test' => Permission::PurgeCompte2,
            'mp@example.test' => Permission::ApproLiquideMp,
        ];
        foreach ($attendus as $email => $permission) {
            $pg = Pg::where('email', $email)->firstOrFail();
            $this->assertTrue($pg->aLaPermission($permission), $email);
        }
    }

    public function test_un_role_sans_outil_ne_donne_pas_de_mode_service(): void
    {
        $pg = Pg::factory()->create();
        $role = $this->donnerRole($pg, [Permission::VoirQveur, Permission::VoirTuysse, Permission::AcheterALaBoutique]);
        $this->donnerRole($pg, []);

        $this->actingAs($pg)->get(route('accueil'))->assertOk()
            ->assertDontSeeHtml('data-test="passer-en-service"')
            ->assertDontSeeHtml('data-test="selecteur-de-mode"')
            ->assertDontSeeHtml('data-test="menu-gerer-role"');
        $this->assertTrue($pg->aLaPermission(Permission::VoirQveur));

        $appartenance = MembreRole::where('pg_id', $pg->id)->where('role_id', $role->id)->firstOrFail();
        $this->post('/mode/service', ['membre_role_id' => $appartenance->id])->assertForbidden();
        $this->get('/service')->assertRedirect(route('accueil'));
    }

    public function test_un_role_qui_perd_ses_outils_sort_du_mode_service(): void
    {
        $pg = Pg::factory()->create();
        $role = $this->donnerRole($pg, [Permission::Buquer]);
        $this->actingAs($pg)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $pg->id)->value('id')]);
        $this->get('/service')->assertOk();

        $role->niveaux()->firstOrFail()->update(['permissions' => [Permission::VoirQveur->value]]);

        $this->get('/service')->assertRedirect(route('accueil'));
    }

    public function test_le_chef_d_un_role_sans_outil_le_gere_depuis_le_mode_pg(): void
    {
        $pg = Pg::factory()->create();
        $role = $this->donnerRole($pg, [Permission::VoirQveur], chef: true);
        $role->update(['gestion_deleguee' => true]);

        $this->actingAs($pg)->get(route('accueil'))->assertOk()
            ->assertSeeHtml('data-test="menu-gerer-role"')
            ->assertSeeHtml(route('roles.gestion', $role));
        $this->get(route('roles.gestion', $role))->assertOk();
    }

    public function test_on_ne_prend_pas_le_role_d_un_autre(): void
    {
        $autre = Pg::factory()->create();
        $this->donnerRole($autre, [Permission::Buquer]);
        $appartenance = MembreRole::where('pg_id', $autre->id)->first();

        $this->actingAs(Pg::factory()->create())->post('/mode/service', ['membre_role_id' => $appartenance->id])->assertNotFound();
    }

    public function test_retour_automatique_au_mode_pg_apres_inactivite(): void
    {
        $pg = Pg::factory()->create();
        $this->donnerRole($pg, [Permission::Buquer]);
        $appartenance = MembreRole::where('pg_id', $pg->id)->first();

        $this->actingAs($pg)->post('/mode/service', ['membre_role_id' => $appartenance->id]);
        $this->travel(10)->minutes();
        $this->get('/service')->assertOk();

        $this->travel(16)->minutes();
        $this->get('/service')->assertRedirect(route('accueil'));
    }
}
