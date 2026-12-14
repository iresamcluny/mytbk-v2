<?php

namespace Tests\Feature\Style;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Règles de rédaction des écrans (guide ui-et-accessibilite.md) : pas de point
 * « · » entre deux mots, pas de bouton « OK », un bouton-icône a un nom.
 */
class TextesDesEcransTest extends TestCase
{
    public function test_pas_de_point_median_entre_deux_mots(): void
    {
        foreach (File::allFiles(resource_path('views/ecrans')) as $fichier) {
            $this->assertStringNotContainsString(' · ', $fichier->getContents(), $fichier->getRelativePathname());
            // Pas non plus de point en tête d'un morceau de phrase (« <span>· après… »).
            $this->assertDoesNotMatchRegularExpression('/>· /', $fichier->getContents(), $fichier->getRelativePathname());
        }
    }

    public function test_pas_de_bouton_ok(): void
    {
        $vues = array_merge(File::allFiles(resource_path('views/ecrans')), File::allFiles(resource_path('views/components')));
        foreach ($vues as $fichier) {
            $this->assertStringNotContainsString('>OK</flux:button>', $fichier->getContents(), $fichier->getRelativePathname());
        }
    }

    public function test_un_bouton_icone_a_un_nom_pour_les_lecteurs_d_ecran(): void
    {
        foreach (File::allFiles(resource_path('views/ecrans')) as $fichier) {
            preg_match_all('#<flux:button\b[^>]*\bicon="[^"]*"[^>]*/>#', $fichier->getContents(), $boutons);
            foreach ($boutons[0] as $bouton) {
                $this->assertStringContainsString('aria-label', $bouton, $fichier->getRelativePathname().' : '.$bouton);
            }
        }
    }
}
