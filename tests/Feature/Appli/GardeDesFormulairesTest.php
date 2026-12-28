<?php

namespace Tests\Feature\Appli;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Le garde anti double envoi (resources/js/app.js) ne doit pas bloquer l'envoi suivant. */
class GardeDesFormulairesTest extends TestCase
{
    public function test_deux_codes_scannes_a_la_suite_partent_tous_les_deux(): void
    {
        // Un formulaire géré par la page ne grise pas son bouton : grisé, il bloque la touche Entrée.
        $this->assertMatchesRegularExpression('/if \(e\.defaultPrevented\) \{\s*return;/', File::get(resource_path('js/app.js')));
    }

    public function test_un_bouton_de_telechargement_resert(): void
    {
        // Vcards : la page reste ouverte après le téléchargement, le bouton est dégrisé.
        $script = File::get(resource_path('js/app.js'));

        $this->assertStringContainsString('setTimeout(degriser, 4000)', $script);
        $this->assertStringContainsString("addEventListener('pageshow', (e) => e.persisted && degriser())", $script);
    }
}
