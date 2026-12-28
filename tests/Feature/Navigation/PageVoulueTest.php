<?php

namespace Tests\Feature\Navigation;

use App\Domaines\Annonces\Annonce;
use App\Domaines\Annonces\StatutAnnonce;
use App\Domaines\Annuaire\Pg;
use App\Livewire\Annonces\ALire;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use Tests\TestCase;

/** Après une interruption (connexion, charte, annonce importante) : la page voulue, jamais un fichier brut. */
class PageVoulueTest extends TestCase
{
    use RefreshDatabase;

    private function lireLAnnonceEnOuvrant(string $adresse)
    {
        $pg = Pg::factory()->create();
        $annonce = Annonce::create(['titre' => 'Coupure', 'importante' => true, 'statut' => StatutAnnonce::Publiee, 'publiee_le' => now(), 'auteur_pg_id' => $pg->id]);
        $this->actingAs($pg)->get($adresse)->assertRedirect(route('annonces.a-lire'));

        return Livewire::actingAs($pg)->test(ALire::class)->call('jaiLu', $annonce->id);
    }

    public function test_apres_une_annonce_on_retrouve_la_page_qu_on_ouvrait(): void
    {
        $this->lireLAnnonceEnOuvrant(route('annuaire', ['recherche' => 'Zébu']))->assertRedirect(route('annuaire', ['recherche' => 'Zébu']));
    }

    public function test_un_fichier_telecharge_pendant_une_annonce_ramene_a_l_accueil(): void
    {
        $this->lireLAnnonceEnOuvrant(route('qveur.vcard', ['promos' => ['225']]))->assertRedirect(route('accueil'));
    }

    public function test_la_connexion_ne_mene_pas_a_un_fichier(): void
    {
        $pg = Pg::factory()->create(['email' => 'zebu@example.test']);
        $this->get(route('settings.donnees.export'))->assertRedirect(route('login'));

        Volt::test('auth.login')->set('identifiant', 'zebu@example.test')->set('password', 'password')->call('login')
            ->assertHasNoErrors()->assertRedirect(route('accueil'));
        $this->assertAuthenticatedAs($pg);
    }
}
