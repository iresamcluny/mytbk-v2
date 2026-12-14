<?php

namespace Tests\Feature\Style;

use App\Domaines\Annuaire\Pg;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Volt\Volt;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Thème « Noël » (Apparence) : un simple changement de jetons, lisible (AA) en
 * clair comme en sombre, et dont le décor s'arrête avec « Animations réduites ».
 */
class ThemeNoelTest extends TestCase
{
    use RefreshDatabase;

    private function css(): string
    {
        return File::get(resource_path('css/theme-noel.css'));
    }

    /** Les jetons d'un bloc du thème, par exemple « html[data-theme='noel'] » ou « …].dark ». */
    private function jetons(string $selecteur): array
    {
        $this->assertSame(1, preg_match('/'.preg_quote($selecteur, '/').' \{(.*?)\n    \}/s', $this->css(), $bloc), "Bloc introuvable : $selecteur");
        preg_match_all('/--mytbk-([a-z0-9-]+):\s*([^;]+);/', $bloc[1], $m, PREG_SET_ORDER);

        return collect($m)->mapWithKeys(fn ($l) => [$l[1] => trim($l[2])])->all();
    }

    private function luminance(string $hex): float
    {
        $hex = ltrim($hex, '#');
        $canaux = array_map(function ($c) {
            $c = hexdec($c) / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, str_split($hex, 2));

        return 0.2126 * $canaux[0] + 0.7152 * $canaux[1] + 0.0722 * $canaux[2];
    }

    private function contraste(string $a, string $b): float
    {
        [$clair, $fonce] = $this->luminance($a) >= $this->luminance($b) ? [$a, $b] : [$b, $a];

        return ($this->luminance($clair) + 0.05) / ($this->luminance($fonce) + 0.05);
    }

    /** Les couleurs « #rrggbb » d'un dégradé. */
    private function couleursDuDegrade(string $degrade): array
    {
        preg_match_all('/#[0-9a-f]{6}/i', $degrade, $m);

        return $m[0];
    }

    public static function variantes(): array
    {
        return [
            'clair' => ["html[data-theme='noel']"],
            'sombre' => ["html[data-theme='noel'].dark"],
        ];
    }

    #[DataProvider('variantes')]
    public function test_les_textes_et_l_accent_ont_un_contraste_aa(string $selecteur): void
    {
        $j = $this->jetons($selecteur);

        foreach (['surface', 'fond', 'surface-2', 'socle'] as $fond) {
            $this->assertGreaterThanOrEqual(4.5, $this->contraste($j['texte'], $j[$fond]), "texte sur $fond");
            $this->assertGreaterThanOrEqual(4.5, $this->contraste($j['texte-doux'], $j[$fond]), "texte doux sur $fond");
        }
        foreach (['surface', 'socle'] as $fond) {
            $this->assertGreaterThanOrEqual(4.5, $this->contraste($j['repere'], $j[$fond]), "accent sur $fond");
        }
        $this->assertGreaterThanOrEqual(4.5, $this->contraste($j['sur-repere'], $j['repere']), 'texte sur accent');
        $this->assertGreaterThanOrEqual(4.5, $this->contraste($j['marque-texte'], $j['marque']), 'texte sur marque');
    }

    #[DataProvider('variantes')]
    public function test_le_texte_des_boutons_en_degrade_reste_lisible_partout(string $selecteur): void
    {
        $j = $this->jetons($selecteur);
        $couleurs = $this->couleursDuDegrade($j['degrade-bouton']);
        $this->assertGreaterThanOrEqual(2, count($couleurs));

        foreach ($couleurs as $couleur) {
            $this->assertGreaterThanOrEqual(4.5, $this->contraste($j['sur-repere'], $couleur), "texte sur $couleur");
        }
    }

    public function test_le_theme_ne_redefinit_que_des_jetons_existants(): void
    {
        $standard = File::get(resource_path('css/app.css'));
        $base = $this->jetons("html[data-theme='noel']");

        foreach (array_keys($base) as $jeton) {
            // Les jetons propres au décor n'existent que dans le thème.
            if (preg_match('/^(or|neige|neige-halo|bulbe-\d)$/', $jeton)) {
                continue;
            }
            $this->assertStringContainsString("--mytbk-$jeton:", $standard, "--mytbk-$jeton n'existe pas dans le thème standard");
        }
        // Le thème sombre redonne les mêmes jetons que le clair.
        $this->assertEqualsCanonicalizing(array_keys($base), array_keys($this->jetons("html[data-theme='noel'].dark")));
    }

    public function test_la_neige_et_la_guirlande_s_arretent_avec_les_animations_reduites(): void
    {
        $css = $this->css();

        $this->assertStringContainsString("html[data-theme='noel'][data-mouvement='reduit'] body::before", $css);
        $this->assertStringContainsString('@media (prefers-reduced-motion: reduce)', $css);
        $this->assertStringContainsString("html[data-theme='noel']:not([data-mouvement='normal']) body::before", $css);
    }

    public function test_pas_de_neige_en_mode_service_ni_sur_les_pages_pleines(): void
    {
        $css = $this->css();

        // La neige n'existe que sur body.socle hors page pleine et hors mode service.
        $this->assertStringContainsString('body.socle:not(.page-pleine):not([data-service])::before', $css);
        $this->assertStringNotContainsString("html[data-theme='noel'] body::before {\n        content", $css);

        $pg = Pg::factory()->create();
        $this->actingAs($pg)->get('/accueil')->assertDontSee('data-service', false);
    }

    public function test_l_ecran_caisse_ne_recoit_jamais_le_theme(): void
    {
        $caisse = File::get(resource_path('views/components/layouts/caisse.blade.php'));
        $this->assertStringContainsString("'toujoursSombre' => true", $caisse);

        $head = File::get(resource_path('views/partials/head.blade.php'));
        $this->assertStringContainsString("localStorage.getItem('mytbk.theme') === 'noel'", $head);
        $this->assertStringContainsString('!@json($toujoursSombre ?? false)', $head);
    }

    public function test_la_page_apparence_propose_le_theme_noel(): void
    {
        $this->actingAs(Pg::factory()->create());

        Volt::test('settings.appearance')
            ->assertSeeHtml('data-test="theme"')
            ->assertSee('Thème')
            ->assertSee('Standard')
            ->assertSee('Noël');
    }

    public function test_le_theme_est_pose_avant_l_affichage_et_apres_chaque_navigation(): void
    {
        $this->actingAs(Pg::factory()->create())->get('/accueil')
            ->assertSee("localStorage.getItem('mytbk.theme')", false)
            ->assertSee("addEventListener('livewire:navigated'", false);
    }
}
