<?php

namespace Tests\Feature\Reglages;

use App\Domaines\Reglages\Reglages;
use App\Livewire\Reglages\ListeReglages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Les secrets d'API (HelloAsso) : stockés chiffrés, jamais réaffichés, jamais
 * dans l'historique en clair, impossibles à « rétablir » depuis l'historique.
 */
class ReglagesChiffresTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_secret_est_stocke_chiffre_et_relu_en_clair_par_le_code(): void
    {
        Reglages::definir('helloasso.client_secret', 'super-secret-42', null);

        $brut = DB::table('reglages')->where('cle', 'helloasso.client_secret')->value('valeur');
        $this->assertStringNotContainsString('super-secret-42', $brut);
        $this->assertSame('super-secret-42', Reglages::valeur('helloasso.client_secret'));

        $historique = DB::table('historique_reglages')->where('cle', 'helloasso.client_secret')->first();
        $this->assertStringNotContainsString('super-secret-42', $historique->nouvelle_valeur);
        $this->assertTrue(Reglages::estEnEcritureSeule('helloasso.client_secret'));
        $this->assertFalse(Reglages::estEnEcritureSeule('helloasso.organisation'));
    }

    public function test_l_ecran_ne_renvoie_jamais_le_secret_et_un_champ_vide_ne_change_rien(): void
    {
        Reglages::definir('helloasso.client_secret', 'super-secret-42', null);
        $admin = $this->adminIresam();

        $this->actingAs($admin)->get('/admin/reglages')->assertOk()->assertDontSee('super-secret-42');

        $ecran = Livewire::actingAs($admin)->test(ListeReglages::class)
            ->assertSet('valeurs.helloasso__client_secret', '')
            ->assertDontSee('super-secret-42')
            ->call('enregistrer', 'helloasso.client_secret');
        $this->assertSame('super-secret-42', Reglages::valeur('helloasso.client_secret'));

        $ecran->set('valeurs.helloasso__client_secret', 'nouveau-secret-43')
            ->call('enregistrer', 'helloasso.client_secret')
            ->assertHasNoErrors()
            ->assertSet('valeurs.helloasso__client_secret', '')
            ->assertSet('dernierChangement', null)
            ->assertDontSee('nouveau-secret-43')
            ->assertDontSee('super-secret-42');
        $this->assertSame('nouveau-secret-43', Reglages::valeur('helloasso.client_secret'));

        // « Rétablir » un secret depuis l'historique (qui ne garde que ***) est refusé.
        $ligne = DB::table('historique_reglages')->where('cle', 'helloasso.client_secret')->orderByDesc('id')->value('id');
        $ecran->call('retablir', $ligne)->assertForbidden();
        $this->assertSame('nouveau-secret-43', Reglages::valeur('helloasso.client_secret'));
    }

    public function test_changer_l_organisation_qui_encaisse_demande_une_confirmation(): void
    {
        Livewire::actingAs($this->adminIresam())->test(ListeReglages::class)
            ->set('valeurs.helloasso__organisation', 'autre-asso')
            ->call('enregistrer', 'helloasso.organisation')
            ->assertSee('Confirmer ce changement sensible ?')
            ->call('confirmerChangement');

        $this->assertSame('autre-asso', Reglages::valeur('helloasso.organisation'));
    }
}
