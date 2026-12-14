<?php

namespace Tests\Feature\Navigation;

use App\Domaines\Annuaire\Pg;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Deux écrans ne portent plus le même titre : « Mon compte » (ce qui est à moi)
 * et « Réglages du site » (ce que règle l'admin).
 */
class TitresDesReglagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_l_ecran_personnel_s_appelle_mon_compte(): void
    {
        $this->actingAs(Pg::factory()->create());

        $this->get('/settings/appearance')
            ->assertOk()
            ->assertSee('Mon compte')
            ->assertDontSee('>Réglages<', false);
    }

    public function test_l_ecran_de_l_admin_s_appelle_reglages_du_site(): void
    {
        $this->actingAs($this->adminIresam());

        $this->get('/admin/reglages')
            ->assertOk()
            ->assertSee('Réglages du site');
    }
}
