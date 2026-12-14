<?php

namespace Tests\Feature\Style;

use App\Domaines\Annuaire\Pg;
use App\Livewire\Mytbk\MonCompte;
use App\Livewire\Reglages\ListeReglages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Coche verte après « Enregistrer » (<x-sauvegarde>) : le serveur envoie
 * l'évènement « enregistre » seulement quand tout s'est bien passé.
 */
class CocheVerteTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_enregistrement_reussi_envoie_l_evenement(): void
    {
        $pg = Pg::factory()->create();

        Livewire::actingAs($pg)->test(MonCompte::class)
            ->set('telephone', '+33 6 12 34 56 78')
            ->call('enregistrerTelephone')
            ->assertDispatched('enregistre');
    }

    public function test_un_enregistrement_refuse_n_envoie_pas_l_evenement(): void
    {
        $pg = Pg::factory()->create();

        Livewire::actingAs($pg)->test(MonCompte::class)
            ->set('telephone', 'pas un numéro')
            ->call('enregistrerTelephone')
            ->assertNotDispatched('enregistre');
    }

    public function test_un_reglage_enregistre_envoie_l_evenement_avec_sa_cle(): void
    {
        Livewire::actingAs($this->adminIresam())->test(ListeReglages::class)
            ->set('valeurs.exances__nombre_promos', '3')
            ->call('enregistrer', 'exances.nombre_promos')
            ->assertDispatched('enregistre', cle: 'exances.nombre_promos')
            ->set('valeurs.exances__nombre_promos', '9999')
            ->call('enregistrer', 'exances.nombre_promos')
            ->assertHasErrors('exances__nombre_promos');
    }

    public function test_les_pages_d_enregistrement_ont_le_conteneur_de_la_coche(): void
    {
        $this->actingAs(Pg::factory()->create())->get('/settings/compte')
            ->assertOk()
            ->assertSee('x-data="sauvegarde"', false);

        $this->actingAs($this->adminIresam())->get('/admin/reglages')
            ->assertOk()
            ->assertSee('x-data="sauvegarde"', false);

        $js = File::get(resource_path('js/sauvegarde.js'));
        $this->assertStringContainsString("Alpine.data('sauvegarde'", $js);
        $this->assertStringContainsString('.sauvegarde-ok', File::get(resource_path('css/app.css')));
    }
}
