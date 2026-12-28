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

    public function test_le_meme_article_scanne_plusieurs_fois_de_suite_est_compte_a_chaque_fois(): void
    {
        // Livewire fusionne deux appels identiques en attente : les codes partent l'un après l'autre.
        $this->assertStringContainsString('this.file = this.file.then(() => this.$wire[methode](code))', File::get(resource_path('js/scan.js')));
        $this->assertStringContainsString('envoyer($refs.code.value)', File::get(resource_path('views/components/champ-scan.blade.php')));
    }

    public function test_un_bouton_de_telechargement_resert(): void
    {
        // Vcards : la page reste ouverte après le téléchargement, le bouton est dégrisé.
        $script = File::get(resource_path('js/app.js'));

        $this->assertStringContainsString('setTimeout(degriser, 4000)', $script);
        $this->assertStringContainsString("addEventListener('pageshow', (e) => e.persisted && degriser())", $script);
    }
}
