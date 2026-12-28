<?php

namespace Tests\Feature\Style;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Permission;
use App\Domaines\Pians\Pians;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Garde-fou de l'interface : les écrans utilisent les jetons de style
 * (text-texte-doux, text-danger, border-ligne…), jamais une couleur Tailwind
 * en dur. Sinon les thèmes à venir ne pourront pas tout changer, et les
 * contrastes ne seraient plus contrôlés au même endroit.
 */
class JetonsDeStyleTest extends TestCase
{
    use RefreshDatabase;

    public function test_les_ecrans_n_utilisent_pas_de_couleur_en_dur(): void
    {
        $motif = '/\b(?:dark:)?(?:hover:|focus:)?(?:text|bg|border|divide|ring)-(?:zinc|gray|neutral|slate|red|green|amber|orange|blue)-\d{2,3}\b/';
        $fautes = [];

        foreach (File::allFiles(resource_path('views/ecrans')) as $fichier) {
            if (preg_match_all($motif, $fichier->getContents(), $trouvees)) {
                $fautes[] = $fichier->getRelativePathname().' : '.implode(', ', array_unique($trouvees[0]));
            }
        }

        $this->assertSame([], $fautes, "Couleurs en dur à remplacer par un jeton (voir resources/css/app.css) :\n".implode("\n", $fautes));
    }

    public function test_le_focus_clavier_et_la_zone_tactile_sont_definis(): void
    {
        $css = File::get(resource_path('css/app.css'));

        $this->assertStringContainsString(':focus-visible', $css);
        $this->assertStringContainsString('--mytbk-focus', $css);
        $this->assertStringContainsString('.zone-tactile', $css);
    }

    public function test_les_outils_du_role_n_ont_pas_de_description_sous_chaque_tuile(): void
    {
        $pg = Pg::factory()->create();
        $this->donnerRole($pg, [Permission::Buquer, Permission::GererStock], Pians::factory()->create());
        $this->actingAs($pg)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $pg->id)->value('id')]);

        $this->get('/service')->assertOk()
            ->assertSee('Ouvrir la caisse')
            ->assertSee('Stock')
            ->assertDontSee('sans PIN')
            ->assertDontSee('liste de courses')
            ->assertDontSee('Mode service · niveau');
    }

    public function test_mon_pin_garde_les_deux_avertissements_utiles(): void
    {
        $pg = Pg::factory()->create();
        $this->donnerRole($pg, [Permission::Buquer], Pians::factory()->create());

        $this->actingAs($pg)->get('/mon-pin')->assertOk()->assertSee('Ne le donne à personne');
    }

    public function test_le_guide_de_style_existe_et_les_consignes_s_y_referent(): void
    {
        $this->assertFileExists(base_path('docs/guides/ui-et-accessibilite.md'));
        $this->assertStringContainsString('docs/guides/ui-et-accessibilite.md', File::get(base_path('AGENTS.md')));
        $this->assertStringContainsString('Aucune couleur en dur', File::get(base_path('AGENTS.md')));
    }

    public function test_le_texte_long_ne_deborde_pas(): void
    {
        $css = File::get(base_path('resources/css/app.css'));
        $this->assertStringContainsString('overflow-wrap: break-word', $css);
        $this->assertStringContainsString('.flex > .flex-1', $css);

    }

    public function test_les_cartes_sont_a_plat_sauf_les_objets_marques(): void
    {
        $css = File::get(base_path('resources/css/app.css'));
        $this->assertStringContainsString('[data-flux-card]:not([data-cadre])', $css);
        $this->assertStringContainsString('border-top: 1px solid var(--mytbk-ligne)', $css);
        $this->assertStringContainsString('data-cadre', File::get(base_path('resources/views/ecrans/carte-bleue/budgets.blade.php')));
    }

    public function test_la_bulle_info_explique_sans_texte_permanent(): void
    {
        $bulle = File::get(base_path('resources/views/components/info.blade.php'));
        $this->assertStringContainsString('aria-label="Explication"', $bulle);
        $this->assertStringContainsString('zone-tactile', $bulle);

        $pg = Pg::factory()->create();
        $this->donnerRole($pg, [Permission::Buquer], Pians::factory()->create());
        $this->actingAs($pg)->get('/accueil')->assertOk()->assertSeeHtml('data-test="info"')->assertSee('Ouvre les outils de tes rôles');
    }

    public function test_un_bouton_en_cours_ne_peut_plus_etre_clique_deux_fois(): void
    {
        $this->assertStringContainsString("button[aria-busy='true']", File::get(base_path('resources/css/app.css')));
        $this->assertStringContainsString('Anti double envoi', File::get(base_path('resources/js/app.js')));
    }

    public function test_les_introductions_des_ecrans_harpags_et_carte_bleue_sont_en_bulle(): void
    {
        foreach (['harpags/exports-compta', 'harpags/suivi-des-bars', 'harpags/soumettre-une-liste', 'harpags/listes-a-valider', 'carte-bleue/budgets', 'carte-bleue/depenses', 'carte-bleue/releve', 'justificatifs/verification'] as $vue) {
            // « <x-info » : la bulle peut aussi proposer un tuto (<x-info tuto="…">).
            $this->assertStringContainsString('<x-info', File::get(base_path("resources/views/ecrans/{$vue}.blade.php")), $vue);
        }
    }

    public function test_la_bulle_info_reste_dans_l_ecran_sur_telephone(): void
    {
        $bulle = File::get(base_path('resources/views/components/info.blade.php'));
        // Sur téléphone, la bulle prend la largeur de l'écran moins la marge, et jamais plus.
        $this->assertStringContainsString('window.innerWidth - 2 * marge', $bulle);
        $this->assertStringContainsString('max-width: calc(100vw - 2rem)', File::get(base_path('resources/css/app.css')));
        // Pas la place en bas de l'écran : la bulle s'ouvre au-dessus.
        $this->assertStringContainsString('window.innerHeight', $bulle);
    }

    public function test_la_hierarchie_typographique_et_le_repere_existent_en_jetons(): void
    {
        $css = File::get(base_path('resources/css/app.css'));
        foreach (['--mytbk-repere', '--color-repere', '.bloc::before', '.lien-action', '.texte-lu', "[data-flux-heading]:not([class*='text-xl'])"] as $attendu) {
            $this->assertStringContainsString($attendu, $css, $attendu);
        }
        $this->assertStringContainsString('lien-action', File::get(base_path('resources/views/components/lien-externe.blade.php')));
    }

    public function test_l_historique_coupe_les_longs_details_au_lieu_de_deborder(): void
    {
        $vue = File::get(base_path('resources/views/components/historique.blade.php'));
        // Les détails sont des phrases, une par ligne : un mot trop long (une adresse, un nom de fichier) se coupe.
        $this->assertStringContainsString('min-w-0 break-words', $vue);
        $this->assertStringNotContainsString('json_encode', $vue);
    }
}
