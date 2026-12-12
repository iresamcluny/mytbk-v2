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

    public function test_un_reglage_sensible_demande_une_confirmation(): void
    {
        $admin = $this->adminIresam();

        Livewire::actingAs($admin)->test(ListeReglages::class)
            ->set('valeurs.argent__decouvert_asso_centimes', '8000')
            ->call('enregistrer', 'argent.decouvert_asso_centimes')
            ->assertSee('Confirmer ce changement sensible ?')
            ->assertSee('5000 (50,00 €)')
            ->assertSee('8000 (80,00 €)');

        $this->assertSame(5000, Reglages::valeur('argent.decouvert_asso_centimes'));

        Livewire::actingAs($admin)->test(ListeReglages::class)
            ->set('valeurs.argent__decouvert_asso_centimes', '8000')
            ->call('enregistrer', 'argent.decouvert_asso_centimes')
            ->call('confirmerChangement')
            ->assertSet('enAttente', null);

        $this->assertSame(8000, Reglages::valeur('argent.decouvert_asso_centimes'));
    }

    public function test_on_peut_abandonner_un_changement_sensible(): void
    {
        Livewire::actingAs($this->adminIresam())->test(ListeReglages::class)
            ->set('valeurs.argent__decouvert_asso_centimes', '8000')
            ->call('enregistrer', 'argent.decouvert_asso_centimes')
            ->call('abandonnerChangement')
            ->assertSet('enAttente', null);

        $this->assertSame(5000, Reglages::valeur('argent.decouvert_asso_centimes'));
    }

    public function test_les_reglages_sont_regroupes_et_filtrables(): void
    {
        Livewire::actingAs($this->adminIresam())->test(ListeReglages::class)
            ->assertSee('PIN serveur')
            ->assertSee('Alcoolémie')
            ->set('recherche', 'découvert')
            ->assertSee('argent.decouvert_asso_centimes')
            ->assertDontSee('pin.essais_max')
            ->set('recherche', 'zzzz')
            ->assertSee('Aucun réglage ne correspond');
    }

    public function test_l_historique_permet_de_retablir_une_ancienne_valeur(): void
    {
        $admin = $this->adminIresam();
        Reglages::definir('pin.essais_max', 4, $admin->id);

        Livewire::actingAs($admin)->test(ListeReglages::class)
            ->assertSee('pin.essais_max')
            ->call('retablir', DB::table('historique_reglages')->value('id'));

        $this->assertSame(3, Reglages::valeur('pin.essais_max'));
        $this->assertSame(2, DB::table('historique_reglages')->where('cle', 'pin.essais_max')->count());
    }
}
