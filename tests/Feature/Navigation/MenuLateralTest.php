<?php

namespace Tests\Feature\Navigation;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Entite;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Permission;
use App\Domaines\Pians\Pians;
use App\Domaines\Sondages\Sondage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Le menu latéral : sélecteur de mode, groupes, Administration repliée, profil. */
class MenuLateralTest extends TestCase
{
    use RefreshDatabase;

    public function test_le_menu_pg_est_range_par_groupes(): void
    {
        $pg = Pg::factory()->create();

        $this->actingAs($pg)->get('/accueil')->assertOk()
            ->assertSeeInOrder(['Accueil', 'Mes buquages', 'Vie de l’école', 'Sondages', 'Amphis', 'Annuaire & Vcard'])
            ->assertDontSee('Revenir au mode PG')
            ->assertDontSee('data-test="selecteur-de-mode"', false)
            ->assertDontSee('data-test="menu-administration"', false);
    }

    public function test_le_mon_pin_serveur_est_dans_le_menu_du_profil_pas_dans_le_menu_lateral(): void
    {
        $pg = Pg::factory()->create();

        $html = $this->actingAs($pg)->get('/accueil')->assertOk()->getContent();

        // Un lien dans le menu du profil du PC, un autre dans celui du téléphone.
        $this->assertSame(2, substr_count($html, 'Mon PIN serveur'));
    }

    public function test_le_selecteur_de_mode_propose_le_mode_pg_et_chaque_role(): void
    {
        $pg = Pg::factory()->create();
        $role = $this->donnerRole($pg, [Permission::Buquer], Pians::factory()->create());

        $this->actingAs($pg)->get('/accueil')->assertOk()
            ->assertSee('data-test="selecteur-de-mode"', false)
            ->assertSee('Mode PG')
            ->assertSee(e($role->nom), false);
    }

    public function test_en_mode_service_le_menu_est_range_avec_le_selecteur_de_mode(): void
    {
        $pg = Pg::factory()->create();
        $this->donnerRole($pg, [Permission::Buquer, Permission::GererStock], Pians::factory()->create());
        $this->actingAs($pg)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $pg->id)->value('id')]);

        $this->get('/service')->assertOk()
            ->assertSeeInOrder(['Outils du rôle', 'Au bar', 'Caisse', 'Stock'])
            ->assertSee('data-test="selecteur-de-mode"', false)
            ->assertDontSee('Vie de l’école');
    }

    public function test_l_administration_est_repliee_sauf_sur_ses_pages(): void
    {
        $admin = $this->adminIresam();

        $this->actingAs($admin)->get('/accueil')->assertOk()
            ->assertSee('data-test="menu-administration"', false)
            ->assertSee('ouvert: false', false);

        $this->get('/admin/pg')->assertOk()->assertSee('ouvert: true', false);
    }

    public function test_un_sondage_a_voter_met_un_badge_sur_le_menu(): void
    {
        $pg = Pg::factory()->create(['created_at' => now()->subMonths(3)]);
        $createur = Pg::factory()->create();
        Sondage::factory()->state(['createur_pg_id' => $createur->id])->publie()->create();

        $html = $this->actingAs($pg)->get('/accueil')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/data-test="menu-sondages".*?>\s*1\s*</s', $html);
    }

    public function test_les_titres_de_groupe_ne_sont_pas_en_capitales(): void
    {
        $css = file_get_contents(resource_path('css/app.css'));
        preg_match('/\.menu-titre \{(.*?)\}/s', $css, $bloc);

        $this->assertNotEmpty($bloc);
        $this->assertStringNotContainsString('uppercase', $bloc[1]);
    }

    public function test_le_tresorier_ne_voit_secours_de_la_caisse_que_si_son_entite_a_une_caisse(): void
    {
        $pg = Pg::factory()->create();
        $role = $this->donnerRole($pg, [Permission::Tresorerie]);
        $role->update(['entite' => Entite::Mp]);
        Pians::factory()->create(['entite' => Entite::Asso, 'a_une_caisse' => true]);
        $this->actingAs($pg)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $pg->id)->value('id')]);

        // Aucun bar MP avec caisse : l'entrée menait à « Ce rôle n'a pas de caisse ».
        $this->get('/service')->assertOk()->assertDontSee('data-test="menu-secours"', false);

        Pians::factory()->create(['entite' => Entite::Mp, 'a_une_caisse' => true]);
        $this->get('/service')->assertOk()->assertSee('data-test="menu-secours"', false);
        $this->get('/service/secours')->assertOk();
    }

    public function test_voir_la_caisse_n_est_propose_qu_a_celui_qui_peut_buquer(): void
    {
        $pg = Pg::factory()->create();
        $this->donnerRole($pg, [Permission::GererProduits], Pians::factory()->create());
        $this->actingAs($pg)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $pg->id)->value('id')]);

        $this->get(route('service.consos'))->assertOk()->assertDontSee('Voir la caisse');
    }
}
