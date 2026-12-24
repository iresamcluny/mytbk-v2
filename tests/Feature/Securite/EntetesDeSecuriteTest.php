<?php

namespace Tests\Feature\Securite;

use App\Domaines\Annuaire\Pg;
use App\Http\Middleware\EntetesDeSecurite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Chaque réponse du site porte les en-têtes de sécurité (voir EntetesDeSecurite).
 */
class EntetesDeSecuriteTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_page_de_connexion_porte_les_en_tetes_de_securite(): void
    {
        $reponse = $this->get('/login')->assertOk();

        foreach (EntetesDeSecurite::ENTETES as $nom => $valeur) {
            $reponse->assertHeader($nom, $valeur);
        }
    }

    public function test_une_page_connectee_et_une_page_d_erreur_les_portent_aussi(): void
    {
        $this->actingAs(Pg::factory()->create())->get('/settings/profile')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->get('/une-page-qui-n-existe-pas')
            ->assertNotFound()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_le_site_ne_s_affiche_pas_dans_le_cadre_d_un_autre_site(): void
    {
        $this->get('/login')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Content-Security-Policy', "frame-ancestors 'self'");
    }

    public function test_la_camera_reste_permise_au_site_pour_le_scan(): void
    {
        $this->assertStringContainsString('camera=(self)', $this->get('/login')->headers->get('Permissions-Policy'));
    }

    public function test_hsts_seulement_en_https(): void
    {
        $this->get('/login')->assertHeaderMissing('Strict-Transport-Security');

        $this->get('https://localhost/login')->assertHeader('Strict-Transport-Security', EntetesDeSecurite::HSTS);
    }

    public function test_une_reponse_qui_a_deja_sa_regle_de_contenu_la_garde(): void
    {
        $requete = request();
        $reponse = (new EntetesDeSecurite)->handle($requete, fn () => response('pdf', 200, [
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]));

        $this->assertSame("default-src 'none'; sandbox", $reponse->headers->get('Content-Security-Policy'));
        $this->assertSame('nosniff', $reponse->headers->get('X-Content-Type-Options'));
    }

    /** L'aperçu d'un fichier envoyé s'ouvre sur le site : pas de SVG, qui peut contenir du script. */
    public function test_l_apercu_des_envois_ne_montre_que_des_photos(): void
    {
        $this->assertSame([], array_diff(config('livewire.temporary_file_upload.preview_mimes'), ['png', 'gif', 'jpg', 'jpeg', 'webp']));
    }
}
