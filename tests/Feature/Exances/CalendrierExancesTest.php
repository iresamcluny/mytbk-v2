<?php

namespace Tests\Feature\Exances;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Exances\CalendrierExances;
use App\Domaines\Reglages\Reglages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Le calendrier des exances de l'accueil, réglé depuis l'admin.
 */
class CalendrierExancesTest extends TestCase
{
    use RefreshDatabase;

    public function test_sans_date_de_debut_pas_de_calendrier(): void
    {
        $this->assertNull(app(CalendrierExances::class)->calendrier());

        $this->actingAs(Pg::factory()->create())->get('/accueil')
            ->assertOk()
            ->assertDontSee('data-test="exances"', false);
    }

    public function test_le_decompte_part_de_la_date_reglee(): void
    {
        Reglages::definir('exances.debut', '2027-01-04', null);
        Reglages::definir('exances.nombre', 10, null);

        $calendrier = app(CalendrierExances::class)->calendrier(Carbon::parse('2027-01-06'));

        // Le 04/01 porte l'exance 10, le 06/01 l'exance 8 : il en reste 8 (du jour compris).
        $this->assertSame(8, $calendrier['restantes']);
        $this->assertSame('2027-01-13', $calendrier['fin']->format('Y-m-d'));
        $jours = $calendrier['mois']['janvier 2027'];
        $this->assertSame([10, 'passee'], [$jours[0]['numero'], $jours[0]['etat']]);
        $this->assertSame([8, 'aujourdhui'], [$jours[2]['numero'], $jours[2]['etat']]);
        $this->assertSame([1, 'a_venir'], [$jours[9]['numero'], $jours[9]['etat']]);
    }

    public function test_avant_le_debut_toutes_les_exances_restent_et_apres_aucune(): void
    {
        Reglages::definir('exances.debut', '2027-01-04', null);
        Reglages::definir('exances.nombre', 10, null);

        $this->assertSame(10, app(CalendrierExances::class)->calendrier(Carbon::parse('2026-12-25'))['restantes']);
        $this->assertSame(0, app(CalendrierExances::class)->calendrier(Carbon::parse('2027-02-01'))['restantes']);
    }

    public function test_l_accueil_affiche_l_exance_du_jour(): void
    {
        Carbon::setTestNow('2027-01-06 12:00');
        Reglages::definir('exances.debut', '2027-01-04', null);
        Reglages::definir('exances.nombre', 10, null);

        $this->actingAs(Pg::factory()->create())->get('/accueil')
            ->assertOk()
            ->assertSee('data-test="exances"', false)
            ->assertSee('Plus que <strong class="tabular-nums">8</strong> exances sur 10', false)
            ->assertSeeInOrder(['data-test="exance-du-jour"', '8</span>'], false);

        Carbon::setTestNow();
    }
}
