<?php

namespace Tests\Feature\Service;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Permission;
use App\Domaines\Pians\Pians;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * L'écran Outils : un admin iresam y trouve les écrans d'administration,
 * un autre rôle non ; plus de mention « la trésorerie arrive ».
 */
class OutilsAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_l_admin_trouve_tous_les_ecrans_d_administration_dans_ses_outils(): void
    {
        $admin = $this->adminIresam();
        $this->actingAs($admin)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $admin->id)->value('id')]);

        $reponse = $this->get('/service')->assertOk();

        foreach (['pg', 'groupes', 'import', 'effacement', 'roles', 'pians', 'reglages', 'sans-alcool', 'sondages'] as $outil) {
            $reponse->assertSee('data-test="ouvrir-admin-'.$outil.'"', false);
        }
        $reponse->assertDontSee('La trésorerie arrive');
    }

    public function test_un_role_ordinaire_n_a_pas_les_outils_d_administration(): void
    {
        $pg = Pg::factory()->create();
        $this->donnerRole($pg, [Permission::Buquer]);
        $this->actingAs($pg)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $pg->id)->value('id')]);

        $this->get('/service')->assertOk()
            ->assertDontSee('ouvrir-admin-', false)
            ->assertDontSee('La trésorerie arrive');
    }

    public function test_la_caisse_est_le_lien_principal_les_autres_outils_sont_des_lignes_d_action(): void
    {
        $pg = Pg::factory()->create();
        $this->donnerRole($pg, [Permission::Buquer, Permission::GererProduits], Pians::factory()->create());
        $this->actingAs($pg)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $pg->id)->value('id')]);

        $html = $this->get('/service')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/class="lien-action lien-action-principal[^"]*"[^>]*data-test="ouvrir-la-caisse"/', $html);
        $this->assertMatchesRegularExpression('/class="lien-action"[^>]*data-test="ouvrir-consos"/', $html);
        // Les permissions du rôle sont repliées, avec leur nombre.
        $this->assertStringContainsString('data-test="repli-permissions"', $html);
    }
}
