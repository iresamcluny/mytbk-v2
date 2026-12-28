<?php

namespace Tests\Feature\Appli;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Les champs au doigt : bon clavier, pas de zoom de l'iPhone, un nom pour les lecteurs d'écran. */
class ChampsSurTelephoneTest extends TestCase
{
    public function test_un_champ_touche_au_doigt_ne_fait_pas_zoomer_l_iphone(): void
    {
        $css = File::get(resource_path('css/app.css'));

        $this->assertMatchesRegularExpression('/@media \(pointer: coarse\) \{\s*input:not[^{]*\{\s*font-size: max\(16px, 1em\)/', $css);
    }

    public function test_un_code_mmk_peut_se_taper_au_micromarche(): void
    {
        // Le pavé de chiffres de l'iPhone n'a ni lettres ni tiret : « MMK-12 » ne pouvait pas s'écrire.
        $this->withViewErrors([]);
        $this->assertStringContainsString('inputmode="text"', Blade::render('<x-champ-scan action="scanner" lettres />'));
        $this->assertStringContainsString('inputmode="numeric"', Blade::render('<x-champ-scan action="scanner" />'));
        $this->assertMatchesRegularExpression('/<x-champ-scan[^>]*\slettres\s/', File::get(resource_path('views/ecrans/micromarche/acheter.blade.php')));
    }

    public function test_la_bulle_d_explication_s_ouvre_sans_popover(): void
    {
        // iPhone avant iOS 17 : la bulle ne s'affichait jamais, la classe doit être posée dans tous les cas.
        $bulle = Blade::render('<x-info>Explication.</x-info>');

        $this->assertStringContainsString("bulle.classList.add('ouverte');", $bulle);
        $this->assertStringNotContainsString('? bulle.showPopover()', $bulle);
        $this->assertMatchesRegularExpression('/\.bulle-info\.ouverte \{\s*display: block/', File::get(resource_path('css/app.css')));
    }

    public function test_les_boutons_et_champs_sans_texte_ont_un_nom_en_francais(): void
    {
        $this->assertSame('Ouvrir ou fermer le menu', __('Toggle sidebar'));
        $this->assertSame('Fermer la fenêtre', __('Close modal'));

        foreach (File::allFiles(resource_path('views/ecrans')) as $fichier) {
            preg_match_all('#<flux:input\b.*wire:model="motifs\..*/>#', $fichier->getContents(), $champs);
            foreach ($champs[0] as $champ) {
                $this->assertMatchesRegularExpression('/\s(aria-label|label)="/', $champ, $fichier->getFilename());
            }
        }
        $this->assertStringContainsString('aria-label="Compté : ', File::get(resource_path('views/ecrans/stock/inventaire.blade.php')));
    }
}
