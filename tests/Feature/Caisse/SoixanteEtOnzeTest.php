<?php

namespace Tests\Feature\Caisse;

use Tests\TestCase;

class SoixanteEtOnzeTest extends TestCase
{
    public function test_les_deux_recherches_de_la_caisse_gardent_le_clin_d_oeil(): void
    {
        foreach (['buquage', '_recherche-hors-ligne'] as $vue) {
            $this->assertStringContainsString('data-soixante-et-onze', file_get_contents(resource_path("views/ecrans/caisse/$vue.blade.php")));
        }
        $this->assertFileExists(public_path('images/71.png'));
    }
}
