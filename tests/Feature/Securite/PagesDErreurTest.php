<?php

namespace Tests\Feature\Securite;

use App\Domaines\Annuaire\Pg;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Les pages d'erreur sont en français, avec une sortie : un PG n'y reste pas bloqué. */
class PagesDErreurTest extends TestCase
{
    use RefreshDatabase;

    public function test_chaque_page_d_erreur_est_en_francais_avec_une_sortie(): void
    {
        config(['app.debug' => false]);
        Route::get('essai-erreur/{code}', fn (int $code) => abort($code));

        foreach ([404 => 'Page introuvable', 419 => 'Page expirée', 429 => 'Trop de demandes', 500 => 'Le site a un problème', 503 => 'MyTBK revient tout de suite'] as $code => $titre) {
            $this->get("/essai-erreur/$code")->assertStatus($code)->assertSee($titre)->assertSee(route('accueil'));
        }
    }

    public function test_une_page_d_erreur_ne_lit_pas_la_base(): void
    {
        DB::enableQueryLog();
        view('errors.500')->render();

        $this->assertSame([], DB::getQueryLog());
    }

    public function test_un_lien_de_confirmation_expire_est_explique_en_francais(): void
    {
        $pg = Pg::factory()->create();

        $this->actingAs($pg)->get('/settings/email/confirmer/abc')
            ->assertForbidden()->assertDontSee('Invalid signature')->assertSee('Ce lien a expiré');
    }

    /** Page ouverte depuis la veille : le jeton du formulaire a expiré, on doit quand même pouvoir se déconnecter. */
    public function test_se_deconnecter_marche_meme_quand_la_page_a_expire(): void
    {
        $this->assertContains('logout', app(ValidateCsrfToken::class)->getExcludedPaths());
    }
}
