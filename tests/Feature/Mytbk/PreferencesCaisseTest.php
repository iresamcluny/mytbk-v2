<?php

namespace Tests\Feature\Mytbk;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Droits\Permission;
use App\Domaines\Pians\Pians;
use App\Livewire\Mytbk\MonCompte;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * « Mon compte » : montrer ou cacher « Comme d'habitude » et « En ce moment »
 * en caisse, pour les PG qui servent.
 */
class PreferencesCaisseTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_pg_qui_sert_voit_et_enregistre_ses_preferences(): void
    {
        $pg = Pg::factory()->create()->refresh(); // relit les valeurs par défaut de la base
        $this->donnerRole($pg, [Permission::Buquer], Pians::factory()->create());

        Livewire::actingAs($pg)->test(MonCompte::class)
            ->assertSeeHtml('data-test="preferences-caisse"')
            ->assertSet('commeDHabitude', true)
            ->assertSet('enCeMoment', false)
            ->set('commeDHabitude', false)
            ->set('enCeMoment', true)
            ->call('enregistrerPreferencesCaisse');

        $pg->refresh();
        $this->assertFalse($pg->caisse_comme_d_habitude);
        $this->assertTrue($pg->caisse_en_ce_moment);
    }

    public function test_un_pg_sans_acces_caisse_ne_voit_pas_les_preferences_et_ne_peut_pas_les_changer(): void
    {
        $pg = Pg::factory()->create();

        Livewire::actingAs($pg)->test(MonCompte::class)
            ->assertDontSeeHtml('data-test="preferences-caisse"')
            ->set('enCeMoment', true)
            ->call('enregistrerPreferencesCaisse')
            ->assertForbidden();

        $this->assertFalse($pg->refresh()->caisse_en_ce_moment);
    }
}
