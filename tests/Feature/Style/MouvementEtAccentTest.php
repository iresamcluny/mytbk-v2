<?php

namespace Tests\Feature\Style;

use App\Domaines\Annuaire\Pg;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Volt\Volt;
use Tests\TestCase;

/**
 * Socle du design : accent et dégradé I-Resam, logo, feuille posée, retours au
 * clic, et réglage « Animations » qui respecte « réduire les animations ».
 */
class MouvementEtAccentTest extends TestCase
{
    use RefreshDatabase;

    public function test_apparence_propose_de_reduire_les_animations(): void
    {
        $this->actingAs(Pg::factory()->create());

        Volt::test('settings.appearance')
            ->assertSeeHtml('data-test="animations"')
            ->assertSee('Animations')
            ->assertSee('Normales')
            ->assertSee('Réduites');
    }

    public function test_le_choix_des_animations_est_applique_avant_l_affichage(): void
    {
        $this->actingAs(Pg::factory()->create())
            ->get('/accueil')
            ->assertOk()
            ->assertSee("localStorage.getItem('mytbk.mouvement')", false)
            ->assertSee('socle', false);
    }

    public function test_le_css_respecte_la_reduction_des_animations(): void
    {
        $css = File::get(resource_path('css/app.css'));

        $this->assertStringContainsString('prefers-reduced-motion: reduce', $css);
        $this->assertStringContainsString("html[data-mouvement='reduit']", $css);
        $this->assertStringContainsString("html:not([data-mouvement='normal'])", $css);
        // L'appui, la section repliable et la barre de chargement sont définis une fois pour tout le site.
        $this->assertStringContainsString(':active:not(:disabled)', $css);
        $this->assertStringContainsString('.repli', $css);
        $this->assertStringContainsString('#nprogress .bar', $css);
    }

    public function test_l_accent_et_le_degrade_sont_ceux_de_l_iresam(): void
    {
        $css = File::get(resource_path('css/app.css'));

        $this->assertStringContainsString('--mytbk-repere: #54489a', $css);
        $this->assertStringContainsString('--mytbk-degrade', $css);
        $this->assertStringContainsString('--color-accent: var(--mytbk-repere)', $css);
    }

    public function test_le_logo_est_la_barre_oblique_de_l_iresam(): void
    {
        $page = $this->actingAs(Pg::factory()->create())->get('/accueil');

        $page->assertSee('logo-iresam-', false)
            ->assertSee('/favicon.svg', false)
            ->assertDontSee('>χ<', false);

        $this->assertFileExists(public_path('favicon.svg'));
        $this->assertFileExists(public_path('favicon.ico'));
        $this->assertFileExists(public_path('apple-touch-icon.png'));
    }

    public function test_la_connexion_suit_le_theme_de_l_appareil(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('logo-iresam-', false)
            ->assertDontSee('class="dark"', false);
    }
}
