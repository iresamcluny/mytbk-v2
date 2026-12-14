<?php

namespace Tests\Feature\Mytbk;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Pians\Pians;
use App\Livewire\Mytbk\Accueil;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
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
            ->assertSeeHtml('data-test="compte-1"')
            ->assertSeeHtml('data-test="compte-2"')
            ->assertSee('Asso')
            ->assertSee('MP')
            ->assertSee('12,34')
            ->assertSee('5,67');
        // Une seule carte pour les deux comptes.
        $this->assertSame(1, substr_count($this->actingAs($pg)->get('/accueil')->getContent(), 'data-test="comptes"'));
    }

    public function test_trois_mouvements_discrets_puis_afficher_plus_jusqu_a_quinze(): void
    {
        $pg = Pg::factory()->create();
        $journal = app(Journal::class);
        $journal->ouvrirCompte(Entite::Asso, $pg->id);
        foreach (range(1, 20) as $i) {
            $journal->enregistrer(new NouvelleEcriture(Entite::Asso, $pg->id, TypeMouvement::RechargeCb, 100 + $i, Canal::Prestataire));
        }

        $this->actingAs($pg);
        $test = Livewire::test(Accueil::class);
        $this->assertSame(3, substr_count($test->html(), 'data-test="mouvement"'));
        $test->assertSeeHtml('data-test="afficher-plus"')->assertSeeHtml('data-test="lien-contester"');

        $test->call('afficherPlus');
        $this->assertSame(15, substr_count($test->html(), 'data-test="mouvement"'));
        $test->assertDontSeeHtml('data-test="afficher-plus"')->assertSeeHtml('data-test="lien-contester"')->assertSee('Mes buquages');
    }

    public function test_l_heure_d_un_mouvement_est_celle_de_l_ecole_pas_l_heure_utc(): void
    {
        $pg = Pg::factory()->create();
        $journal = app(Journal::class);
        $journal->ouvrirCompte(Entite::Asso, $pg->id);

        // 00 h 53 UTC = 01 h 53 à Paris en décembre.
        Carbon::setTestNow(Carbon::parse('2026-12-14 00:53:00', 'UTC'));
        $journal->enregistrer(new NouvelleEcriture(Entite::Asso, $pg->id, TypeMouvement::RechargeCb, 500, Canal::Prestataire, motif: 'Recharge de nuit'));
        Carbon::setTestNow();

        $this->actingAs($pg);
        Livewire::test(Accueil::class)->assertSee('14/12 01:53')->assertDontSee('14/12 00:53');
    }

    public function test_un_compte_mp_absent_est_signale_au_lieu_de_disparaitre(): void
    {
        $pg = Pg::factory()->create();
        app(Journal::class)->ouvrirCompte(Entite::Asso, $pg->id);

        $this->actingAs($pg)->get('/accueil')
            ->assertOk()
            ->assertSeeHtml('data-test="compte-2"')
            ->assertSee('Pas de compte MP');
    }

    public function test_les_mouvements_sont_melanges_avec_le_bar_d_origine_et_filtrables_par_bar(): void
    {
        $pg = Pg::factory()->create();
        $bar = Pians::factory()->create(['nom' => 'Foys', 'entite' => Entite::Mp]);
        $journal = app(Journal::class);
        $journal->ouvrirCompte(Entite::Asso, $pg->id);
        $journal->ouvrirCompte(Entite::Mp, $pg->id);
        $journal->enregistrer(new NouvelleEcriture(Entite::Asso, $pg->id, TypeMouvement::RechargeCb, 1111, Canal::Prestataire, motif: 'Recharge test'));
        $journal->enregistrer(new NouvelleEcriture(Entite::Mp, $pg->id, TypeMouvement::ApproEspeces, 2222, Canal::Caisse, piansId: $bar->id, motif: 'Appro test'));

        $this->actingAs($pg);
        $test = Livewire::test(Accueil::class)
            ->assertSee('Recharge test')
            ->assertSee('Appro test')
            ->assertSee('Foys');

        // Un menu de filtre, une option par bar ou service : Foys, et le compte Asso sans bar.
        $test->assertSeeHtml('data-test="filtre-2-'.$bar->id.'"')
            ->assertSeeHtml('data-test="filtre-1-0"');

        // Filtre Foys : seul le mouvement de ce bar reste.
        $test->call('filtrer', '2-'.$bar->id)
            ->assertSee('Appro test')
            ->assertDontSee('Recharge test');

        // Filtre « sans bar » du compte Asso : seule la recharge reste.
        $test->call('filtrer', '1-0')
            ->assertSee('Recharge test')
            ->assertDontSee('Appro test');

        // Un filtre inconnu retombe sur « Tout ».
        $test->call('filtrer', 'n-importe-quoi')->assertSet('filtre', 'tout');
    }

    public function test_sans_choix_a_faire_pas_de_menu_de_filtre_et_la_provenance_est_en_texte(): void
    {
        $pg = Pg::factory()->create();
        $journal = app(Journal::class);
        $journal->ouvrirCompte(Entite::Asso, $pg->id);
        $journal->enregistrer(new NouvelleEcriture(Entite::Asso, $pg->id, TypeMouvement::RechargeCb, 1111, Canal::Prestataire, motif: 'Recharge test'));

        $this->actingAs($pg);
        Livewire::test(Accueil::class)
            ->assertSee('Recharge test')
            ->assertDontSeeHtml('data-test="filtres"')
            ->assertSee('Asso, ')
            ->assertSee('11,11');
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
