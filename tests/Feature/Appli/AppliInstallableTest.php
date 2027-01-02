<?php

namespace Tests\Feature\Appli;

use App\Domaines\Annuaire\Pg;
use App\Livewire\Aide\InstallerAppli;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Volt\Volt;
use Tests\TestCase;

/**
 * MyTBK s'installe comme une appli (Android, iPhone, Windows) : manifeste,
 * icônes, service worker minimal, encart « Installer l'appli » dans Mon compte.
 */
class AppliInstallableTest extends TestCase
{
    use RefreshDatabase;

    public function test_le_manifeste_decrit_une_appli_installable(): void
    {
        $manifeste = json_decode(File::get(public_path('manifest.json')), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame('MyTBK', $manifeste['name']);
        $this->assertSame('MyTBK', $manifeste['short_name']);
        $this->assertSame('/accueil', $manifeste['start_url']);
        $this->assertSame('standalone', $manifeste['display']);
        $this->assertSame('/', $manifeste['scope']);

        $tailles = collect($manifeste['icons'])->map(fn ($i) => $i['sizes'].' '.$i['purpose'])->all();
        $this->assertContains('192x192 any', $tailles);
        $this->assertContains('512x512 any', $tailles);
        $this->assertContains('512x512 maskable', $tailles);
    }

    public function test_les_icones_existent_a_la_bonne_taille(): void
    {
        $manifeste = json_decode(File::get(public_path('manifest.json')), true);

        foreach ($manifeste['icons'] as $icone) {
            $chemin = public_path(ltrim($icone['src'], '/'));
            $this->assertFileExists($chemin);
            [$largeur, $hauteur] = getimagesize($chemin);
            $this->assertSame($icone['sizes'], "{$largeur}x{$hauteur}", $icone['src']);
        }
    }

    public function test_chaque_page_annonce_le_manifeste(): void
    {
        $this->get('/login')->assertOk()
            ->assertSee('<link rel="manifest" href="/manifest.json" />', false)
            ->assertSee('apple-mobile-web-app-title', false);
    }

    public function test_le_service_worker_ne_met_aucune_page_en_cache(): void
    {
        $sw = File::get(public_path('sw.js'));

        // Une seule entrée en cache : la page « Pas de réseau ». Jamais un solde ni un buquage.
        $this->assertStringContainsString("PAGE_HORS_LIGNE = '/hors-ligne.html'", $sw);
        $this->assertStringNotContainsString('cache.put', $sw);
        $this->assertStringNotContainsString('addAll', $sw);
        $this->assertSame(1, substr_count($sw, 'cache.add('));
        $this->assertFileExists(public_path('hors-ligne.html'));
    }

    public function test_mon_compte_propose_d_installer_l_appli(): void
    {
        $this->actingAs(Pg::factory()->create())->get('/settings/compte')->assertOk()
            ->assertSee('data-test="installer-appli"', false)
            ->assertSee('Sur l’écran d’accueil');
    }

    public function test_l_en_tete_du_telephone_mene_au_tuto_d_installation(): void
    {
        $this->actingAs(Pg::factory()->create())->get('/accueil')->assertOk()
            ->assertSee('data-test="entete-installer"', false)
            ->assertSee(route('aide.installer'), false);
    }

    public function test_le_tuto_d_installation_montre_les_etapes_en_images(): void
    {
        $page = $this->actingAs(Pg::factory()->create())->get(route('aide.installer'))->assertOk()
            ->assertSee('Sur iPhone')
            ->assertSee('Sur Android');

        foreach (InstallerAppli::ETAPES_IPHONE as $etape) {
            $page->assertSee('images/installer/'.$etape['image'], false);
            [$largeur, $hauteur] = getimagesize(public_path('images/installer/'.$etape['image']));
            $this->assertSame([720, $etape['hauteur']], [$largeur, $hauteur], $etape['image']);
        }
    }

    public function test_le_tuto_d_installation_demande_d_etre_connecte(): void
    {
        $this->get(route('aide.installer'))->assertRedirect(route('login'));
    }

    public function test_rester_connecte_est_decoche_par_defaut(): void
    {
        // Sur un PC ou un téléphone partagé, on ne garde le compte ouvert que si la personne le demande.
        Volt::test('auth.login')->assertSet('remember', false);
    }

    public function test_tirer_pour_actualiser_epargne_la_caisse(): void
    {
        $js = File::get(resource_path('js/appli.js'));

        $this->assertStringContainsString('[x-data^="caisse"]', $js);
        $this->assertStringContainsString('data-sans-rafraichir', $js);
        $this->assertStringContainsString('import "./appli";', File::get(resource_path('js/app.js')));
    }

    public function test_tirer_pour_actualiser_ne_perd_pas_une_saisie_en_cours(): void
    {
        // Un geste vers le bas dans une fenêtre (« Nouveau compte ») rechargeait la page.
        $this->assertStringContainsString('dialog, [popover]', File::get(resource_path('js/appli.js')));

        // Un panier, une réception ou un comptage commencé ne part pas non plus.
        foreach (['commandes/prise', 'micromarche/acheter', 'boutique/acheter', 'stock/reception', 'stock/inventaire'] as $vue) {
            $this->assertStringContainsString('data-sans-rafraichir', File::get(resource_path("views/ecrans/$vue.blade.php")), $vue);
        }
    }
}
