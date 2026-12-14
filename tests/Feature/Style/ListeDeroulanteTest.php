<?php

namespace Tests\Feature\Style;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Livewire\Argent\EnvoyerAUnPg;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Listes déroulantes : tout <flux:select> affiche la liste du site (bouton +
 * liste au style des champs) à la place du menu natif du navigateur. Le vrai
 * <select> reste dans la page : c'est lui que Livewire lit.
 */
class ListeDeroulanteTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_select_du_site_affiche_la_liste_maison(): void
    {
        $pg = Pg::factory()->create();
        foreach (Entite::cases() as $entite) {
            app(Journal::class)->ouvrirCompte($entite, $pg->id);
        }

        Livewire::actingAs($pg)->test(EnvoyerAUnPg::class)
            // Le <select> garde wire:model et data-test : rien ne change pour Livewire ni pour les tests.
            ->assertSeeHtml('x-data="liste"')
            ->assertSeeHtml('class="liste-native"')
            ->assertSeeHtml('wire:model.live="entite"')
            ->assertSeeHtml('data-test="entite"')
            // Le bouton et la liste visibles, pilotés par resources/js/liste.js.
            ->assertSeeHtml('role="combobox"')
            ->assertSeeHtml('role="listbox"')
            ->assertSeeHtml('data-liste-bouton')
            // La largeur demandée par l'écran va au conteneur, pas au <select> caché.
            ->assertSeeHtml('class="liste sm:max-w-80"')
            ->assertSee('Compte Asso')
            ->assertSee('Compte MP');
    }

    public function test_aucun_ecran_n_ecrit_un_select_natif_a_la_main(): void
    {
        $fautes = [];
        foreach (File::allFiles(resource_path('views/ecrans')) as $fichier) {
            if (preg_match('/<select\b/', $fichier->getContents())) {
                $fautes[] = $fichier->getRelativePathname();
            }
        }

        $this->assertSame([], $fautes, "Menu natif du navigateur : utilise <flux:select> (liste au style du site) dans :\n".implode("\n", $fautes));
    }

    public function test_la_liste_a_son_script_et_ses_styles_en_jetons(): void
    {
        $this->assertStringContainsString('import "./liste";', File::get(resource_path('js/app.js')));

        $js = File::get(resource_path('js/liste.js'));
        $this->assertStringContainsString("Alpine.data('liste'", $js);
        // Choisir une ligne prévient Livewire comme le ferait le menu natif.
        $this->assertStringContainsString("new Event('change', { bubbles: true })", $js);

        $css = File::get(resource_path('css/app.css'));
        $debut = strpos($css, ':where(.liste)');
        $this->assertNotFalse($debut);
        $bloc = substr($css, $debut);
        foreach (['.liste-bouton', '.liste-panneau', '.liste-option', 'var(--mytbk-surface)', 'var(--mytbk-ligne)', 'var(--mytbk-repere)'] as $attendu) {
            $this->assertStringContainsString($attendu, $bloc);
        }
        // Aucune couleur en dur (hors ombres) : les thèmes changent tout.
        $this->assertSame(0, preg_match('/#[0-9a-fA-F]{3,8}\b/', $bloc));
        // L'apparition est une animation CSS courte, coupée par « Réduire les animations ».
        $this->assertStringContainsString('animation: liste-arrive 120ms', $bloc);
    }
}
