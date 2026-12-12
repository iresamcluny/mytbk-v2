<?php

namespace Tests\Feature\Style;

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
}
