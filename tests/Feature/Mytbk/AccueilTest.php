<?php

namespace Tests\Feature\Mytbk;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Livewire\Mytbk\Accueil;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Accueil MyTBK et habillage des pages sur téléphone.
 */
class AccueilTest extends TestCase
{
    use RefreshDatabase;

    public function test_les_deux_soldes_sont_affiches(): void
    {
        $pg = Pg::factory()->create();
        $journal = app(Journal::class);
        $journal->ouvrirCompte(Entite::Asso, $pg->id);
        $journal->ouvrirCompte(Entite::Mp, $pg->id);
        $journal->enregistrer(new NouvelleEcriture(Entite::Asso, $pg->id, TypeMouvement::RechargeCb, 1234, Canal::Prestataire));
        $journal->enregistrer(new NouvelleEcriture(Entite::Mp, $pg->id, TypeMouvement::ApproEspeces, 567, Canal::Caisse));

        $this->actingAs($pg)->get('/accueil')
            ->assertOk()
            ->assertSee('Compte 1 · Asso')
            ->assertSee('Compte 2 · MP')
            ->assertSee('12,34')
            ->assertSee('5,67');
    }

    public function test_cinq_mouvements_puis_afficher_plus_jusqu_a_quinze_puis_mes_buquages(): void
    {
        $pg = Pg::factory()->create();
        $journal = app(Journal::class);
        $journal->ouvrirCompte(Entite::Asso, $pg->id);
        foreach (range(1, 20) as $i) {
            $journal->enregistrer(new NouvelleEcriture(Entite::Asso, $pg->id, TypeMouvement::RechargeCb, 100 + $i, Canal::Prestataire));
        }

        $this->actingAs($pg);
        $test = Livewire::test(Accueil::class);
        $this->assertSame(5, substr_count($test->html(), '<li class="flex justify-between'));
        $test->assertSeeHtml('data-test="afficher-plus-1"')->assertDontSeeHtml('data-test="lien-contester"');

        $test->call('afficherPlus', (string) Entite::Asso->value);
        $this->assertSame(15, substr_count($test->html(), '<li class="flex justify-between'));
        $test->assertDontSeeHtml('data-test="afficher-plus-1"')->assertSeeHtml('data-test="lien-contester"')->assertSee('Mes buquages');
    }

    public function test_un_compte_mp_absent_est_signale_au_lieu_de_disparaitre(): void
    {
        $pg = Pg::factory()->create();
        app(Journal::class)->ouvrirCompte(Entite::Asso, $pg->id);

        $this->actingAs($pg)->get('/accueil')
            ->assertOk()
            ->assertSee('Compte 2 · MP')
            ->assertSee('Tu n’as pas de compte MP', false);
    }

    public function test_bouton_retour_sur_les_pages_autres_que_l_accueil(): void
    {
        $this->actingAs(Pg::factory()->create());

        $this->get('/accueil')->assertDontSee('data-test="bouton-retour"', false);
        $this->get('/mon-pin')->assertSee('data-test="bouton-retour"', false);
    }

    public function test_le_bandeau_de_test_est_hors_de_la_grille_du_menu(): void
    {
        $this->actingAs(Pg::factory()->create());

        $html = $this->get('/accueil')->getContent();

        // Le bandeau ne doit pas être collant ni au-dessus du menu du téléphone :
        // il est avant le bloc qui contient le menu, et n'est pas « sticky ».
        $this->assertLessThan(strpos($html, 'data-flux-sidebar'), strpos($html, 'data-test="bandeau-test"'));
        $this->assertDoesNotMatchRegularExpression('/class="[^"]*sticky[^"]*"[^>]*data-test="bandeau-test"/', $html);
    }
}
