<?php

namespace Tests\Feature\Exances;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Exances\CalendrierExances;
use App\Domaines\Reglages\Reglages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * Le compte à rebours des exances de l'accueil, réglé depuis l'admin.
 */
class CalendrierExancesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Trois prom's à Cluny : seules les deux dernières (225, 226) comptent.
        Pg::factory()->create(['buque' => 'Loupette', 'fams' => '12', 'tbk' => 'Cl', 'promo' => '225']);
        Pg::factory()->create(['buque' => 'Xdxdxd', 'fams' => '12-45', 'tbk' => 'Cl', 'promo' => '226']);
        Pg::factory()->create(['buque' => 'Ancien', 'fams' => '12', 'tbk' => 'Cl', 'promo' => '224']);
        Pg::factory()->create(['buque' => 'Autre', 'fams' => '12', 'tbk' => 'Ch', 'promo' => '226']);
        Pg::factory()->create(['buque' => 'Gros', 'fams' => '80', 'tbk' => 'Cl', 'promo' => '226']);
    }

    private function exances(string $aujourdhui): ?array
    {
        return app(CalendrierExances::class)->duJour(Carbon::parse($aujourdhui));
    }

    public function test_sans_date_pas_d_exances(): void
    {
        $this->assertNull($this->exances('2027-01-01'));

        $this->actingAs(Pg::factory()->create())->get('/accueil')
            ->assertOk()
            ->assertDontSee('data-test="exances"', false);
    }

    public function test_a_12_jours_on_fete_les_fams_12_des_deux_dernieres_proms(): void
    {
        Reglages::definir('exances.date', '2027-02-15', null);

        $exances = $this->exances('2027-02-03');

        $this->assertSame(12, $exances['compteur']);
        $this->assertSame(['225', '226'], $exances['promos']);
        $this->assertSame(['Loupette 12 Cl225', 'Xdxdxd 12-45 Cl226'], $exances['pg']->map->nomAffiche()->all());
    }

    public function test_le_compteur_apparait_a_la_plus_grosse_fams_et_disparait_apres_0(): void
    {
        Reglages::definir('exances.date', '2027-02-15', null);

        $this->assertNull($this->exances('2026-11-26'), '81 jours : au-delà de la plus grosse fam\'s (80)');
        $this->assertSame(80, $this->exances('2026-11-27')['compteur']);
        $this->assertSame(0, $this->exances('2027-02-15')['compteur']);
        $this->assertNull($this->exances('2027-02-16'));
    }

    public function test_fams_double_prend_le_premier_numero(): void
    {
        $this->assertSame(12, CalendrierExances::numeroDeFams('12-45'));
        $this->assertSame(92, CalendrierExances::numeroDeFams('92'));
        $this->assertNull(CalendrierExances::numeroDeFams(null));
    }

    public function test_l_accueil_affiche_l_exance_du_jour(): void
    {
        Carbon::setTestNow('2027-02-03 12:00');
        Reglages::definir('exances.date', '2027-02-15', null);

        $this->actingAs(Pg::factory()->create(['tbk' => 'Ch']))->get('/accueil')
            ->assertOk()
            ->assertSee('Exance <span class="tabular-nums">12</span>', false)
            ->assertSeeInOrder(['C’est l’exance de', 'Loupette 12 Cl225', 'et', 'Xdxdxd 12-45 Cl226'], false)
            ->assertDontSee('Ancien 12');

        Carbon::setTestNow();
    }

    public function test_une_fois_l_exance_0_passee_on_ne_lit_plus_les_pg(): void
    {
        Reglages::definir('exances.date', '2027-02-15', null);

        DB::enableQueryLog();
        $this->assertNull($this->exances('2027-02-16'));

        $this->assertSame([], array_filter(array_column(DB::getQueryLog(), 'query'), fn (string $q) => str_contains($q, 'from `pg`')));
    }

    public function test_le_bloc_cache_n_est_pas_calcule(): void
    {
        $this->mock(CalendrierExances::class, fn (MockInterface $m) => $m->shouldNotReceive('duJour'));

        $this->actingAs(Pg::factory()->create(['accueil_blocs_caches' => ['exances']]))->get('/accueil')
            ->assertOk()
            ->assertDontSee('data-test="exances"', false);
    }

    public function test_l_exance_change_a_minuit_a_l_heure_de_l_ecole(): void
    {
        Reglages::definir('exances.date', '2027-02-15', null);

        Carbon::setTestNow(Carbon::parse('2027-02-02 23:59', 'Europe/Paris')->utc());
        $this->assertSame(13, app(CalendrierExances::class)->duJour()['compteur']);
        Carbon::setTestNow(Carbon::parse('2027-02-03 00:01', 'Europe/Paris')->utc());
        $this->assertSame(12, app(CalendrierExances::class)->duJour()['compteur']);
    }
}
