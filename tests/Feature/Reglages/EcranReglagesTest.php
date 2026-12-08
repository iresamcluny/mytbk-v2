<?php

namespace Tests\Feature\Reglages;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Reglages\Reglages;
use App\Livewire\Reglages\ListeReglages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * L'écran admin des réglages (dont la date de début des exances).
 */
class EcranReglagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_pg_sans_le_droit_n_y_a_pas_acces(): void
    {
        $this->actingAs(Pg::factory()->create())->get('/admin/reglages')->assertForbidden();
    }

    public function test_l_admin_regle_la_date_des_exances_et_peut_annuler(): void
    {
        $admin = $this->adminIresam();
        $this->actingAs($admin)->get('/admin/reglages')->assertOk()->assertSee('exances.date');

        Livewire::actingAs($admin)->test(ListeReglages::class)
            ->set('valeurs.exances__date', '2027-01-04')
            ->call('enregistrer', 'exances.date')
            ->assertHasNoErrors()
            ->assertSee('Réglage « exances.date » enregistré.');

        $this->assertSame('2027-01-04', Reglages::valeur('exances.date'));
        $this->assertTrue(DB::table('historique')->where('action', 'reglage.modifie')->exists());

        Livewire::actingAs($admin)->test(ListeReglages::class)
            ->set('valeurs.exances__nombre_promos', '3')
            ->call('enregistrer', 'exances.nombre_promos')
            ->call('annulerDernierChangement');

        $this->assertSame(2, Reglages::valeur('exances.nombre_promos'));
    }

    public function test_une_date_ou_un_nombre_invalide_est_refuse(): void
    {
        Livewire::actingAs($this->adminIresam())->test(ListeReglages::class)
            ->set('valeurs.exances__date', '2027-02-30')
            ->call('enregistrer', 'exances.date')
            ->assertHasErrors('exances__date')
            ->set('valeurs.exances__nombre_promos', '9999')
            ->call('enregistrer', 'exances.nombre_promos')
            ->assertHasErrors('exances__nombre_promos')
            ->set('valeurs.exances__tbk', '')
            ->call('enregistrer', 'exances.tbk')
            ->assertHasErrors('exances__tbk');

        $this->assertNull(Reglages::valeur('exances.date'));
        $this->assertSame(2, Reglages::valeur('exances.nombre_promos'));
        $this->assertSame('Cl', Reglages::valeur('exances.tbk'));
    }

    public function test_vider_la_date_retire_le_calendrier(): void
    {
        Reglages::definir('exances.date', '2027-01-04', null);

        Livewire::actingAs($this->adminIresam())->test(ListeReglages::class)
            ->set('valeurs.exances__date', '')
            ->call('enregistrer', 'exances.date')
            ->assertHasNoErrors();

        $this->assertNull(Reglages::valeur('exances.date'));
    }
}
