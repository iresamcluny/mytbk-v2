<?php

namespace Tests\Feature\Style;

use App\Livewire\Annuaire\ListePg;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Squelette de chargement : la liste des comptes en a un, caché tant que rien
 * ne se recharge, et le CSS l'anime sans échapper à « Réduire les animations ».
 */
class SqueletteDeChargementTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_liste_des_comptes_a_son_squelette(): void
    {
        $admin = $this->adminIresam();
        $this->actingAs($admin);

        Livewire::test(ListePg::class)
            ->assertSeeHtml('aria-label="Chargement"')
            ->assertSeeHtml('wire:target="recherche,etat,groupe,gotoPage,previousPage,nextPage"');
    }

    public function test_le_squelette_est_une_animation_css(): void
    {
        $css = File::get(resource_path('css/app.css'));

        $this->assertStringContainsString('.squelette-ligne', $css);
        $this->assertStringContainsString('animation: brillance', $css);
    }
}
