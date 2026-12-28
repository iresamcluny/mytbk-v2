<?php

namespace Tests\Feature\Appli;

use Tests\TestCase;

/**
 * Une action qui n'aboutit pas est expliquée en français (resources/js/incidents.js) :
 * sans ce fichier, Livewire demande « This page has expired » en anglais, et un réseau
 * coupé ne montre rien du tout.
 */
class IncidentsTest extends TestCase
{
    public function test_page_expiree_et_reseau_coupe_sont_expliques_en_francais(): void
    {
        $this->assertStringContainsString('import "./incidents";', file_get_contents(resource_path('js/app.js')));

        $script = file_get_contents(resource_path('js/incidents.js'));

        $this->assertStringContainsString('response.status === 419', $script);
        $this->assertStringContainsString('Cette page est restée ouverte trop longtemps', $script);
        $this->assertStringContainsString('onFailure', $script);
        $this->assertStringContainsString('Vérifie ta connexion', $script);
    }
}
