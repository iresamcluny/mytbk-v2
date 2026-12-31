<?php

namespace Tests\Feature\Securite;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Caisse\GestionConsos;
use App\Domaines\Caisse\Produit;
use App\Domaines\Droits\Permission;
use App\Domaines\Pians\Pians;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * Le proxy a resservi à un PG une image avec le cookie de session d'un autre :
 * rien de ce qu'il peut garder ne doit porter de cookie (voir CacheSansCookie).
 */
class CacheSansCookieTest extends TestCase
{
    use RefreshDatabase;

    private function sansCookie(Response $reponse): void
    {
        $this->assertSame([], $reponse->headers->getCookies(), 'Cette réponse peut être gardée : elle ne doit porter aucun cookie.');
        $this->assertTrue($reponse->headers->hasCacheControlDirective('private'));
        $this->assertFalse($reponse->headers->hasCacheControlDirective('public'));
    }

    private function jamaisGardee(Response $reponse): void
    {
        $this->assertTrue($reponse->headers->hasCacheControlDirective('no-store'), (string) $reponse->headers->get('Cache-Control'));
        $this->assertFalse($reponse->headers->hasCacheControlDirective('public'));
    }

    public function test_une_image_que_le_navigateur_garde_part_sans_cookie(): void
    {
        Storage::fake('local');
        $bar = Pians::factory()->create();
        $zident = Pg::factory()->create();
        $this->donnerRole($zident, [Permission::Buquer, Permission::GererProduits], $bar);
        $kro = Produit::factory()->create(['pians_id' => $bar->id]);
        app(GestionConsos::class)->changerImage($kro, UploadedFile::fake()->image('kro.png', 100, 100), $zident);

        $reponse = $this->actingAs($zident)->get($kro->fresh()->adresseImage())->assertOk();

        $this->sansCookie($reponse->baseResponse);
        $this->assertSame('604800', (string) $reponse->baseResponse->headers->getCacheControlDirective('max-age'));
    }

    public function test_un_fichier_sans_duree_de_garde_n_est_jamais_garde(): void
    {
        // Une réponse « fichier » de Laravel est « public » par défaut : polices, justificatifs, PDF.
        Route::middleware('web')->get('/essai-fichier', fn () => response()->file(base_path('composer.json')));

        $this->jamaisGardee($this->actingAs(Pg::factory()->create())->get('/essai-fichier')->assertOk()->baseResponse);
    }

    public function test_une_page_garde_son_cookie_et_n_est_jamais_gardee(): void
    {
        $reponse = $this->get('/login')->assertOk()->assertCookie(config('session.cookie'));

        $this->jamaisGardee($reponse->baseResponse);
    }

    public function test_une_reponse_sans_session_ne_change_pas(): void
    {
        Route::get('/essai-public', fn () => response('js', 200, ['Cache-Control' => 'public, max-age=60']));

        $this->assertTrue($this->get('/essai-public')->baseResponse->headers->hasCacheControlDirective('public'));
    }
}
