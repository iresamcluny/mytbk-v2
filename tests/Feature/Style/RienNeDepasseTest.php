<?php

namespace Tests\Feature\Style;

use Illuminate\Support\Facades\File;
use Symfony\Component\Finder\SplFileInfo;
use Tests\TestCase;

/**
 * « Rien ne dépasse de l'écran » : les règles communes d'app.css, et ce qu'un
 * écran ne doit pas faire. La vraie mesure, page par page dans un navigateur,
 * est tests/navigateur/debordements.mjs (tâche « debordements » de la CI).
 */
class RienNeDepasseTest extends TestCase
{
    public function test_les_regles_communes_sont_dans_app_css(): void
    {
        $css = File::get(resource_path('css/app.css'));

        $this->assertStringContainsString("Rien ne dépasse de l'écran", $css);
        // Les boutons passent à la ligne, les onglets défilent, les segments se partagent la largeur.
        $this->assertMatchesRegularExpression('/\[data-flux-button\]:where\(\.h-10, \.h-8, \.h-6\) \{[^}]*white-space: normal/s', $css);
        $this->assertMatchesRegularExpression('/\[data-flux-navbar\] \{[^}]*overflow-x: auto/s', $css);
        $this->assertMatchesRegularExpression('/\[data-flux-radio-group-segmented\] > \* \{[^}]*min-width: 0/s', $css);
        // Les blocs peuvent rétrécir, dans la couche « base » pour qu'une classe d'écran (min-w-40) l'emporte.
        $this->assertMatchesRegularExpression('/@layer base \{.*?\[data-flux-main\] :where\(div[^{]*\{\s*min-width: 0/s', $css);
    }

    public function test_une_rangee_qui_defile_de_cote_n_affiche_pas_de_barre_grise(): void
    {
        // La barre de défilement sous les onglets de la caisse ressemblait à un chargement.
        $vue = File::get(resource_path('views/ecrans/caisse/buquage.blade.php'));

        preg_match_all('/class="([^"]*overflow-x-auto[^"]*)" data-sans-glissement/', $vue, $rangees);
        $this->assertNotEmpty($rangees[1]);
        foreach ($rangees[1] as $classes) {
            $this->assertStringContainsString('sans-barre', $classes);
        }
    }

    public function test_aucun_ecran_n_impose_une_largeur_plus_grande_qu_un_petit_telephone(): void
    {
        // min-w-56 et plus (14 rem = 280 px en très grand texte) ne tient pas dans 320 px :
        // écrire min-w-[min(14rem,100%)], ou réserver la classe aux écrans larges (sm:min-w-56).
        $fautes = [];
        foreach (File::allFiles(resource_path('views')) as $fichier) {
            /** @var SplFileInfo $fichier */
            if (preg_match_all('/(?<![:\w-])min-w-(\d+)\b/', $fichier->getContents(), $trouves)) {
                foreach ($trouves[1] as $taille) {
                    if ((int) $taille >= 56) {
                        $fautes[] = $fichier->getRelativePathname().' : min-w-'.$taille;
                    }
                }
            }
        }

        $this->assertSame([], $fautes);
    }

    public function test_la_ci_mesure_toutes_les_pages_dans_un_navigateur(): void
    {
        $this->assertFileExists(base_path('tests/navigateur/debordements.mjs'));
        $this->assertStringContainsString('node tests/navigateur/debordements.mjs', File::get(base_path('.github/workflows/tests.yml')));
    }
}
