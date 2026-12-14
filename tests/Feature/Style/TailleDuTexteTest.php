<?php

namespace Tests\Feature\Style;

use App\Domaines\Annuaire\Pg;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Volt\Volt;
use Tests\TestCase;

/**
 * Apparence : taille du texte réglable, et thème qui suit l'appareil par défaut
 * (la page n'est plus forcée en sombre).
 */
class TailleDuTexteTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_page_apparence_propose_trois_tailles_de_texte(): void
    {
        $this->actingAs(Pg::factory()->create());

        Volt::test('settings.appearance')
            ->assertSeeHtml('data-test="taille-du-texte"')
            ->assertSee('Taille du texte')
            ->assertSee('Normal')
            ->assertSee('Grand')
            ->assertSee('Très grand');
    }

    public function test_la_taille_choisie_est_appliquee_avant_l_affichage_et_en_css(): void
    {
        $pg = Pg::factory()->create();
        $this->actingAs($pg)->get('/accueil')
            ->assertSee("localStorage.getItem('mytbk.taille')", false)
            // wire:navigate efface les attributs de <html> : on les repose après chaque navigation.
            ->assertSee("addEventListener('livewire:navigated'", false);

        $css = File::get(resource_path('css/app.css'));
        $this->assertStringContainsString("html[data-taille='grand']", $css);
        $this->assertStringContainsString("html[data-taille='tres-grand']", $css);
    }

    public function test_les_pages_ne_sont_plus_forcees_en_sombre(): void
    {
        $pg = Pg::factory()->create();

        // Le thème (clair, sombre ou système) est posé par le réglage de l'appareil.
        $this->actingAs($pg)->get('/accueil')->assertDontSee('<html lang="fr" class="dark">', false);
        $this->get('/confidentialite')->assertDontSee('<html lang="fr" class="dark">', false);
    }
}
