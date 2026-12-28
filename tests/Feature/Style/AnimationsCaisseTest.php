<?php

namespace Tests\Feature\Style;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Retours animés de la caisse et du micromarché : courts, en CSS (donc
 * retirés par « Réduire les animations »), sans changer l'usage à une main.
 */
class AnimationsCaisseTest extends TestCase
{
    public function test_les_animations_sont_courtes_et_en_css(): void
    {
        $css = File::get(resource_path('css/app.css'));

        foreach (['arrivee-ligne', 'gonfle', 'coche'] as $nom) {
            $this->assertStringContainsString("@keyframes $nom", $css);
        }
        $this->assertStringContainsString('.ligne-arrive', $css);
        $this->assertStringContainsString('.coche path', $css);

        // Rien au-delà de 300 ms dans ce bloc.
        $debut = strpos($css, '@keyframes arrivee-ligne');
        $bloc = substr($css, $debut, strpos($css, 'Focus visible au clavier') - $debut);
        preg_match_all('/animation:[^;]*?(\d+)ms/', $bloc, $durees);
        $this->assertNotEmpty($durees[1]);
        foreach ($durees[1] as $ms) {
            $this->assertLessThanOrEqual(300, (int) $ms);
        }

        // « Réduire les animations » coupe toutes les animations.
        $this->assertStringContainsString("html[data-mouvement='reduit'] *", $css);
    }

    public function test_la_caisse_anime_le_panier_et_la_validation(): void
    {
        $vue = File::get(resource_path('views/ecrans/caisse/buquage.blade.php'));
        $this->assertStringContainsString('ligne-arrive', $vue);
        $this->assertStringContainsString("rejouer(\$el, 'gonfle')", $vue);
        $this->assertStringContainsString('class="coche', $vue);
        $this->assertStringContainsString('rejouer(element, classe)', File::get(resource_path('js/caisse.js')));
    }

    public function test_le_message_de_la_caisse_passe_devant_le_pave_du_pin(): void
    {
        // « PIN faux. » était assombri, sous le voile de la fenêtre du PIN (z-50).
        $vue = File::get(resource_path('views/ecrans/caisse/buquage.blade.php'));

        $this->assertMatchesRegularExpression('/fixed inset-x-0 bottom-24 z-60 [^"]*"\s*role="status"/', $vue);
        $this->assertDoesNotMatchRegularExpression('/fixed inset-0 z-(6|7|8|9)0/', $vue);
    }

    public function test_le_micromarche_anime_le_panier_et_l_achat(): void
    {
        $vue = File::get(resource_path('views/ecrans/micromarche/acheter.blade.php'));
        $this->assertStringContainsString('ligne-arrive', $vue);
        $this->assertStringContainsString('gonfle', $vue);
        $this->assertStringContainsString('class="coche', $vue);
        $this->assertStringContainsString('appui', $vue);
    }
}
