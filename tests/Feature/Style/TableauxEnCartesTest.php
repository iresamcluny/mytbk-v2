<?php

namespace Tests\Feature\Style;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Sur téléphone, un tableau marqué data-cartes devient une pile de cartes :
 * chaque cellule (sauf la première, qui est le titre, et les actions) doit
 * donc porter le nom de sa colonne.
 */
class TableauxEnCartesTest extends TestCase
{
    public function test_le_css_prevoit_les_cartes_sur_telephone(): void
    {
        $css = File::get(resource_path('css/app.css'));

        $this->assertStringContainsString('table[data-cartes]', $css);
        $this->assertStringContainsString('content: attr(data-label)', $css);
    }

    public function test_chaque_cellule_d_un_tableau_en_cartes_a_son_libelle(): void
    {
        $vus = 0;

        foreach (File::allFiles(resource_path('views/ecrans')) as $fichier) {
            $vue = $fichier->getContents();
            if (! str_contains($vue, 'data-cartes')) {
                continue;
            }
            $vus++;

            preg_match_all('#<flux:table\.row\b.*?</flux:table\.row>#s', $vue, $lignes);
            foreach ($lignes[0] as $ligne) {
                if (str_contains($ligne, 'colspan')) {
                    continue;
                }
                preg_match_all('#<flux:table\.cell\b[^>]*>#', $ligne, $cellules);
                $avecLibelle = collect($cellules[0])->filter(fn ($c) => str_contains($c, 'data-label='))->count();
                // La première cellule est le titre ; une dernière cellule sans libellé = les actions.
                $this->assertGreaterThanOrEqual(
                    count($cellules[0]) - 2,
                    $avecLibelle,
                    $fichier->getRelativePathname().' : une cellule n\'a pas de data-label.'
                );
            }
        }

        $this->assertGreaterThan(0, $vus);
    }
}
