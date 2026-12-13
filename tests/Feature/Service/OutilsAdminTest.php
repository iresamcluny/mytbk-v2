<?php

namespace Tests\Feature\Service;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Permission;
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
}
