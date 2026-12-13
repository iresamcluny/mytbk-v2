<?php

namespace Tests\Feature\Style;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Le dégradé I-Resam des boutons pleins reste lisible : le texte (blanc en
 * thème clair, sombre en thème sombre) garde un contraste AA (4,5) sur
 * chaque point du dégradé.
 */
class DegradeDesBoutonsTest extends TestCase
{
    public function test_le_degrade_des_boutons_a_un_contraste_aa_dans_les_deux_themes(): void
    {
        $css = File::get(resource_path('css/app.css'));

        preg_match_all('/--mytbk-degrade-bouton: linear-gradient\(([^;]+)\);/', $css, $blocs);
        $this->assertCount(2, $blocs[1], 'un dégradé de bouton pour le thème clair, un pour le sombre');

        foreach ([[$blocs[1][0], '#ffffff'], [$blocs[1][1], '#18181b']] as [$degrade, $texte]) {
            preg_match_all('/#[0-9a-f]{6}/i', $degrade, $points);
            $this->assertCount(3, $points[0]);
            foreach ($points[0] as $couleur) {
                $this->assertGreaterThanOrEqual(4.5, $this->contraste($couleur, $texte), "$couleur sur $texte");
            }
        }
    }

    public function test_les_petits_boutons_gardent_le_violet_plein(): void
    {
        $css = File::get(resource_path('css/app.css'));

        $this->assertStringContainsString(':not([class~="h-6"]):not([class~="h-8"])', $css);
        $this->assertStringContainsString('var(--mytbk-degrade-bouton)', $css);
    }

    private function luminance(string $hex): float
    {
        $canaux = array_map(fn ($c) => hexdec($c) / 255, str_split(ltrim($hex, '#'), 2));
        [$r, $g, $b] = array_map(fn ($c) => $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4, $canaux);

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }

    private function contraste(string $a, string $b): float
    {
        [$clair, $sombre] = [max($this->luminance($a), $this->luminance($b)), min($this->luminance($a), $this->luminance($b))];

        return ($clair + 0.05) / ($sombre + 0.05);
    }
}
