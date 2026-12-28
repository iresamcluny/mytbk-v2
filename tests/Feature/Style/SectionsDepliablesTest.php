<?php

namespace Tests\Feature\Style;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Une section <details> ouverte par la personne se refermait à chaque mise à jour de la page
 * par Livewire : toutes les 5 secondes en cuisine, au premier appui ailleurs.
 */
class SectionsDepliablesTest extends TestCase
{
    public function test_une_section_depliee_reste_ouverte_quand_la_page_se_met_a_jour(): void
    {
        $fautes = [];
        foreach (File::allFiles(resource_path('views/ecrans')) as $vue) {
            preg_match_all('/<details\b[^>]*>/', $vue->getContents(), $balises);
            foreach ($balises[0] as $balise) {
                if (! str_contains($balise, 'wire:ignore.self')) {
                    $fautes[] = $vue->getRelativePathname().' : '.$balise;
                }
            }
        }

        $this->assertSame([], $fautes, 'Ajoute wire:ignore.self : sinon Livewire referme la section.');
    }
}
