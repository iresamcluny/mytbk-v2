<?php

namespace Tests\Feature\Appli;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Ce que voit un PG quand ça ne marche pas : toujours du français, une sortie,
 * et jamais un bouton mort sans explication (resources/js/pannes.js).
 */
class PannesTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{int, string}> */
    public static function erreurs(): array
    {
        return [
            'introuvable' => [404, 'Page introuvable'],
            'expirée' => [419, 'Page expirée'],
            'trop d’essais' => [429, 'Trop d’essais d’un coup'],
            'souci' => [500, 'MyTBK a eu un souci'],
            'mise à jour' => [503, 'MyTBK se met à jour'],
        ];
    }

    #[DataProvider('erreurs')]
    public function test_les_pages_d_erreur_sont_en_francais(int $code, string $titre): void
    {
        config(['app.debug' => false]);
        Route::get('essai-erreur', fn () => abort($code));

        $this->get('essai-erreur')
            ->assertStatus($code)
            ->assertSee($titre)
            ->assertSee('data-test="page-erreur"', false)
            // Pendant une mise à jour, les fichiers du site manquent : la page n'en dépend pas.
            ->assertDontSee('/build/assets');
    }

    public function test_une_adresse_inconnue_n_affiche_pas_l_anglais_de_laravel_mais_garde_nos_messages(): void
    {
        config(['app.debug' => false]);
        Route::get('essai-message', fn () => abort(404, 'Pas de PDF pour cette réservation.'));

        $this->get('n-existe-pas')->assertNotFound()->assertSee('n’existe plus')->assertDontSee('could not be found');
        $this->get('essai-message')->assertNotFound()->assertSee('Pas de PDF pour cette réservation.');
    }

    public function test_une_requete_livewire_ratee_affiche_un_bandeau_en_francais(): void
    {
        $this->assertStringContainsString('import "./pannes";', File::get(resource_path('js/app.js')));
        $script = File::get(resource_path('js/pannes.js'));

        $this->assertStringContainsString('interceptRequest', $script);
        $this->assertStringContainsString('Cette page est restée ouverte trop longtemps', $script);
        $this->assertStringContainsString('Pas de réseau', $script);
        // Retour arrière : le solde affiché est relu.
        $this->assertStringContainsString('$refresh()', $script);
    }

    public function test_la_fenetre_detaillee_des_erreurs_n_existe_que_hors_production(): void
    {
        config(['app.debug' => false]);
        $this->get('login')->assertDontSee('mytbk-debug');

        config(['app.debug' => true]);
        $this->get('login')->assertSee('mytbk-debug');
    }
}
