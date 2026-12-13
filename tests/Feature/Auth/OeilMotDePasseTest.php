<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Chaque champ de mot de passe a son « œil » pour voir ce qu'on tape.
 * Les PIN (chiffres, pas des mots de passe) n'en ont pas.
 */
class OeilMotDePasseTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_page_de_connexion_a_l_oeil(): void
    {
        $this->get('/login')->assertOk()->assertSee('fluxInputViewable', false);
    }

    public function test_tout_champ_mot_de_passe_des_pages_de_compte_est_affichable(): void
    {
        $fichiers = collect(File::allFiles(resource_path('views/livewire')))
            ->filter(fn ($f) => str_ends_with($f->getFilename(), '.blade.php'));

        $this->assertNotEmpty($fichiers);

        foreach ($fichiers as $fichier) {
            $texte = File::get($fichier->getPathname());
            // Chaque balise <flux:input … type="password" …> doit porter « viewable ».
            preg_match_all('#<flux:input\b[^>]*type="password"[^>]*>#s', $texte, $balises);
            foreach ($balises[0] as $balise) {
                $this->assertStringContainsString('viewable', $balise, $fichier->getRelativePathname().' : un mot de passe sans œil.');
            }
        }
    }
}
