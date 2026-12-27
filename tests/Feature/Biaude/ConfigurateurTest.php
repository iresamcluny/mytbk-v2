<?php

namespace Tests\Feature\Biaude;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Biaude\Apparences;
use App\Domaines\Biaude\Bandes;
use App\Domaines\Biaude\Blasons;
use App\Domaines\Biaude\ExempleBiaude;
use App\Domaines\Biaude\FichiersBiaude;
use App\Domaines\Biaude\Galons;
use App\Domaines\Biaude\OptionsBiaude;
use App\Domaines\Biaude\PageBiaude;
use App\Domaines\Biaude\Zones;
use App\Domaines\Droits\Permission;
use App\Livewire\Biaude\Configurateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * « Ma Biaude », ouverte depuis Ressources : les droits, les fichiers
 * déposés sur le serveur, et rien de sous licence dans le dépôt (public).
 * La 3D elle-même est en JavaScript (resources/js/biaude).
 */
class ConfigurateurTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function pgAvecRessources(array $attributs = []): Pg
    {
        $pg = Pg::factory()->create($attributs);
        $this->donnerRole($pg, [Permission::VoirQveur]);

        return $pg;
    }

    public function test_sans_le_droit_ressources_la_page_et_les_fichiers_sont_refuses(): void
    {
        Storage::disk('local')->put('biaude/biaude.glb', 'modele');
        $pg = Pg::factory()->create();

        $this->actingAs($pg)->get(route('qveur.biaude'))->assertForbidden();
        $this->actingAs($pg)->get(route('qveur.biaude.fichier', 'modele'))->assertForbidden();
    }

    public function test_il_faut_etre_connecte(): void
    {
        $this->get(route('qveur.biaude'))->assertRedirect(route('login'));
        $this->get(route('qveur.biaude.fichier', 'modele'))->assertRedirect(route('login'));
    }

    public function test_la_page_ressources_mene_a_la_biaude_et_on_en_revient(): void
    {
        $pg = $this->pgAvecRessources();

        $this->actingAs($pg)->get(route('qveur'))->assertOk()->assertSee(route('qveur.biaude'), false);
        $this->actingAs($pg)->get(route('qveur.biaude'))->assertOk()->assertSee('aria-label="Retour : Ressources"', false);
    }

    public function test_sans_le_modele_la_page_le_dit_au_lieu_de_rester_vide(): void
    {
        $this->actingAs($this->pgAvecRessources())->get(route('qveur.biaude'))->assertOk()
            ->assertSee('data-test="biaude-absente"', false)
            ->assertDontSee('x-data="biaude(', false);
    }

    public function test_avec_le_modele_la_moutarde_commence_par_la_buque_et_la_fams_du_pg(): void
    {
        Storage::disk('local')->put('biaude/biaude.glb', 'modele');
        $pg = $this->pgAvecRessources(['buque' => 'Zouk', 'fams' => '92-123']);

        Livewire::actingAs($pg)->test(Configurateur::class)
            ->assertSeeHtml('data-test="biaude"')
            ->assertDontSeeHtml('data-test="biaude-absente"')
            ->assertViewHas('options', fn (array $options) => $options['buque'] === 'Zouk'
                && $options['fams'] === '92-123'
                && $options['pg'] === $pg->id
                && str_contains($options['fichiers']['modele'], '/qveur/biaude/fichiers/modele?v=')
                // Pas déposé : l'élément commence vide, la page marche quand même.
                && $options['fichiers']['zados'] === null);
    }

    public function test_un_fichier_depose_est_servi_avec_son_type(): void
    {
        Storage::disk('local')->put('biaude/biaude.glb', 'modele');
        $pg = $this->pgAvecRessources();

        $this->actingAs($pg)->get(route('qveur.biaude.fichier', 'modele'))->assertOk()
            ->assertHeader('Content-Type', 'model/gltf-binary')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->actingAs($pg)->get(route('qveur.biaude.fichier', 'zados'))->assertNotFound(); // pas déposé
        $this->actingAs($pg)->get(route('qveur.biaude.fichier', 'inconnu'))->assertNotFound();
    }

    public function test_aucun_fichier_sous_licence_n_est_dans_les_dossiers_du_depot(): void
    {
        $noms = array_column(FichiersBiaude::FICHIERS, 0);
        foreach (['resources', 'docs', 'public/icones'] as $dossier) {
            foreach (File::allFiles(base_path($dossier)) as $fichier) {
                $this->assertNotContains($fichier->getFilename(), $noms, $fichier->getPathname());
            }
        }
        // Le guide nomme chaque fichier à déposer.
        $guide = File::get(base_path('docs/guides/installer-la-biaude-3d.md'));
        foreach ($noms as $nom) {
            $this->assertStringContainsString($nom, $guide);
        }
    }

    public function test_la_3d_n_est_chargee_que_sur_sa_page_et_rien_ne_vient_d_un_autre_site(): void
    {
        // Hors d'app.js (chargé par toutes les pages) : chaque vue de la biaude appelle son entrée.
        $this->assertStringNotContainsString('import "./biaude";', File::get(resource_path('js/app.js')));
        foreach (['configurateur', '_vue'] as $vue) {
            $this->assertStringContainsString("@vite('resources/js/biaude.js')", File::get(resource_path("views/ecrans/biaude/$vue.blade.php")));
        }
        $page = File::get(resource_path('js/biaude.js'));
        $this->assertStringContainsString("import('./biaude/scene')", $page);
        $this->assertStringNotContainsString("from 'three'", $page);

        foreach ([resource_path('js/biaude.js'), resource_path('css/biaude.css'), ...File::files(resource_path('js/biaude'))] as $fichier) {
            $this->assertDoesNotMatchRegularExpression('#https?://#', File::get((string) $fichier), (string) $fichier);
        }
    }

    public function test_la_page_propose_les_32_bandes_avec_des_couleurs_connues(): void
    {
        Storage::disk('local')->put('biaude/biaude.glb', 'modele');
        $this->assertCount(32, Bandes::LISTE);
        foreach (Bandes::pourLaPage() as $bande) {
            foreach (array_filter([...$bande['couleurs'], $bande['points']]) as $couleur) {
                $this->assertMatchesRegularExpression('/^#[0-9a-f]{6}$/', $couleur);
            }
        }
        $this->assertSame('Rouge, mauve', Bandes::couleursEnMots('matous'));
        $this->assertSame('Noir à points verts', Bandes::couleursEnMots('dauphins'));

        $this->actingAs($this->pgAvecRessources())->get(route('qveur.biaude'))->assertOk()
            ->assertSee('Matoüs (Rouge, mauve)')
            ->assertSee('Zorient’s (Rouge, or)');
    }

    public function test_chaque_blason_a_une_bande_un_dessin_sur_et_son_credit_affiche(): void
    {
        $fichiers = collect(File::files(resource_path('blasons')))->reject(fn ($f) => $f->getExtension() === 'md')
            ->mapWithKeys(fn ($f) => [$f->getFilenameWithoutExtension() => $f->getFilename()])->all();
        $this->assertEqualsCanonicalizing(array_keys(Blasons::LISTE), array_keys($fichiers));
        $this->assertSame([], array_diff(array_keys(Blasons::LISTE), array_keys(Bandes::LISTE)));

        $licences = File::get(resource_path('blasons/LICENCES.md'));
        foreach (Blasons::LISTE as $bande => $blason) {
            $this->assertStringContainsString("`{$fichiers[$bande]}`", $licences);
            $this->assertStringContainsString($blason['auteur'], $licences);
            // Un dessin, et rien qui s'exécute ou vienne d'un autre site.
            $chemin = resource_path('blasons/'.$fichiers[$bande]);
            if (str_ends_with($chemin, '.png')) {
                $this->assertSame('image/png', File::mimeType($chemin), $bande);

                continue;
            }
            $this->assertDoesNotMatchRegularExpression('/<script|<foreignObject|\son\w+=|javascript:|href="https?:/i', File::get($chemin), $bande);
        }

        Storage::disk('local')->put('biaude/biaude.glb', 'modele');
        Livewire::actingAs($this->pgAvecRessources())->test(Configurateur::class)
            ->assertViewHas('options', fn (array $options) => $options['blasons']['goujons'] === [
                'nom' => 'de la Meuse',
                'credit' => 'Thom.lanaud, CC BY-SA 3.0',
                'page' => 'https://commons.wikimedia.org/wiki/File:Blason_d%C3%A9partement_fr_Meuse.svg',
            ])
            ->assertSeeHtml('creditDuBlason.page');
    }

    public function test_seules_les_bandes_sans_region_francaise_n_ont_pas_de_blason(): void
    {
        $dessinesParLeCode = ['matous', 'piafs']; // Paris, dans blasons.js
        $sansBlason = array_diff(array_keys(Bandes::LISTE), array_keys(Blasons::LISTE), $dessinesParLeCode);

        $this->assertEqualsCanonicalizing(['outrems', 'zorients', 'pecos', 'dz'], $sansBlason);
    }

    public function test_les_zones_grises_sont_les_memes_partout(): void
    {
        $zones = array_keys(Zones::noms());
        $this->assertCount(7, $zones);
        preg_match_all('/^    (\w+): \{ panneau/m', File::get(resource_path('js/biaude/zones.js')), $surLeModele);
        $this->assertSame($zones, $surLeModele[1]);

        Storage::disk('local')->put('biaude/biaude.glb', 'modele');
        $page = $this->actingAs($this->pgAvecRessources())->get(route('qveur.biaude'))->assertOk();
        foreach ($zones as $zone) {
            $this->assertContains("zone_$zone", Apparences::PIECES);
            $this->assertStringContainsString("zone_$zone: [", File::get(resource_path('js/biaude/tissus.js')));
            // Dans l'arbre au survol, et dans la bulle (téléphone, clavier).
            $page->assertSee("data-test=\"arbre-$zone\"", false)->assertSee("data-test=\"zone-$zone\"", false);
        }
        $page->assertSee('data-test="griser-zone"', false)->assertSee('data-test="replier"', false)->assertSee('data-test="retirer-posee"', false);
    }

    public function test_les_galons_ont_un_dessin_une_place_et_se_choisissent(): void
    {
        $js = fn (string $nom) => File::get(resource_path("js/biaude/$nom.js"));
        foreach (array_diff(array_keys(Galons::STYLES), ['drapeau', 'image']) as $style) {
            $this->assertMatchesRegularExpression("/^    $style\\(dessin/m", $js('rubans'), $style);
        }
        foreach (array_keys(Galons::DRAPEAUX) as $drapeau) {
            $this->assertMatchesRegularExpression("/^    $drapeau(: \\[|\\(dessin)/m", $js('drapeaux'), $drapeau);
        }

        Storage::disk('local')->put('biaude/biaude.glb', 'modele');
        $page = $this->actingAs($this->pgAvecRessources())->get(route('qveur.biaude'))->assertOk();
        foreach (Galons::PLACES as $place => $nom) {
            if ($place !== 'epaule') {
                $this->assertMatchesRegularExpression("/^ +$place: /m", $js('galons'), $place);
            }
            // Au survol du bouton, et dans la liste de la bulle (téléphone, clavier).
            $page->assertSee("data-test=\"arbre-galon-$place\"", false)->assertSee('value="'.$place.'"', false);
        }
        $page->assertSee('data-test="retirer-galon"', false)->assertSee('data-test="dupliquer-galon"', false);
    }

    public function test_l_icone_des_fanals_est_facultative(): void
    {
        Storage::disk('local')->put('biaude/biaude.glb', 'modele');
        $pg = $this->pgAvecRessources();
        $this->actingAs($pg)->get(route('qveur.biaude'))->assertOk()->assertSee('Fanals')->assertDontSee('<img src="'.url('qveur/biaude/fichiers/icone-fanal'), false);

        Storage::disk('local')->put('biaude/icone-fanal.webp', 'image');
        $this->actingAs($pg)->get(route('qveur.biaude'))->assertOk()->assertSee('<img src="'.url('qveur/biaude/fichiers/icone-fanal'), false);
    }

    public function test_la_3d_ne_se_redessine_que_si_quelque_chose_change(): void
    {
        $scene = File::get(resource_path('js/biaude/scene.js'));
        $this->assertStringContainsString('if (vue === vueDessinee && !aRedessiner && !enLueur && !enMouvement) return;', $scene);
        $this->assertStringContainsString('rendu.shadowMap.autoUpdate = false;', $scene);
    }

    public function test_chaque_element_a_son_bouton_et_sa_bulle(): void
    {
        Storage::disk('local')->put('biaude/biaude.glb', 'modele');
        $page = $this->actingAs($this->pgAvecRessources())->get(route('qveur.biaude'))->assertOk();

        foreach (['moutarde', 'zados', 'gris', 'col', 'rallonge', 'fanaux', 'bande', 'manches', 'poches', 'galons', 'patchs', 'sauvegardes'] as $element) {
            $page->assertSee('data-piece="'.$element.'"', false)->assertSee("x-show=\"bulle === '$element'\"", false);
        }
        // Tout enlever, et poser un patch : on peut revenir en arrière.
        $page->assertSee('data-test="reinitialiser"', false)
            ->assertSee('data-test="annuler-reinitialiser"', false)
            ->assertSee('data-test="annuler-pose"', false);
    }

    public function test_la_suppression_d_une_apparence_peut_etre_annulee_et_les_gestes_restent_tactiles(): void
    {
        $vue = File::get(resource_path('views/ecrans/biaude/configurateur.blade.php'));
        $this->assertStringContainsString('data-test="annuler-suppression"', $vue);

        $css = File::get(resource_path('css/biaude.css'));
        // Focus du site (suit les thèmes) et curseur d'au moins 44 px.
        $this->assertStringContainsString('outline: 3px solid var(--mytbk-focus);', $css);
        $this->assertStringNotContainsString('var(--biaude-moutarde);'."\n".'    outline-offset', $css);
        $this->assertMatchesRegularExpression('/\.biaude-reglage input \{[^}]*height: 2\.75rem;/s', $css);
    }

    public function test_la_page_donne_la_limite_d_images_et_la_relecture_tolere_une_image_manquante(): void
    {
        Livewire::actingAs($this->pgAvecRessources())->test(Configurateur::class)
            ->assertViewHas('options', fn (array $options) => $options['limites']['images'] === 20);

        // Une image introuvable ne doit pas empêcher d'ouvrir le reste de l'apparence.
        $js = File::get(resource_path('js/biaude.js'));
        $this->assertStringContainsString('async function lireSiPossible', $js);
        $this->assertStringContainsString('aEnvoyer > limites.images', $js);
    }

    public function test_la_page_suit_les_jetons_du_site_sans_les_redefinir(): void
    {
        $css = File::get(resource_path('css/biaude.css'));
        // Un jeton redéfini ici figerait la page hors du clair, du sombre et des thèmes.
        $this->assertDoesNotMatchRegularExpression('/^\s*--(mytbk|color)-[a-z-]+\s*:/m', $css);

        // Et la page ne force pas la classe « dark » : les panneaux suivraient le sombre même en thème clair.
        $vue = File::get(resource_path('views/ecrans/biaude/configurateur.blade.php'));
        $this->assertDoesNotMatchRegularExpression('/class="[^"]*\bbiaude\b[^"]*\bdark\b/', $vue);
    }

    public function test_le_ciel_est_clair_en_mode_clair_et_bleu_nuit_en_mode_sombre(): void
    {
        $css = File::get(resource_path('css/biaude.css'));
        $images = File::get(resource_path('js/biaude/decor-image.js'));

        $this->assertMatchesRegularExpression('/^\.biaude \{\s*--biaude-fond:[^;]*#f4f9fe/m', $css);
        $this->assertMatchesRegularExpression('/^\.dark \.biaude \{\s*--biaude-fond:[^;]*#0a0e2c/m', $css);
        // Les images gardées peignent les mêmes ciels que la page.
        foreach (['#f4f9fe', '#9cc5e8', '#4a62c4', '#0a0e2c'] as $couleur) {
            $this->assertStringContainsString($couleur, $images);
        }
    }

    /** La première fois, et pour une nouvelle biaude, on voit la biaude d'exemple. */
    public function test_la_biaude_d_exemple_est_une_apparence_acceptee(): void
    {
        $exemple = ExempleBiaude::reglages();
        $this->assertSame(['LEONE', '133'], [$exemple['moutarde']['buque'], $exemple['moutarde']['fams']]);
        $this->assertTrue(Validator::make(['options' => $exemple['options']], OptionsBiaude::regles())->passes());
        $this->assertEmpty(array_filter(array_keys($exemple['pieces']), fn (string $p) => ! Apparences::estUnePiece($p)));
        $this->assertSame(['#1d2a5c'], array_values(array_unique(array_column($exemple['options']['zones'], 'couleur'))));

        $pg = $this->pgAvecRessources();
        $this->assertSame($exemple, app(PageBiaude::class)->pour($pg)['exemple']);

        Storage::disk('local')->put('biaude/biaude.glb', 'modele');
        $this->actingAs($pg)->get(route('qveur.biaude'))->assertOk()->assertSee('data-test="nouvelle-biaude"', false);
        $js = File::get(resource_path('js/biaude.js'));
        $this->assertStringContainsString('else await this.ouvrirAuDepart();', $js);
        $this->assertStringContainsString('const derniere = this.apparences[0];', $js); // ce qu'il a enregistré passe avant l'exemple
    }
}
