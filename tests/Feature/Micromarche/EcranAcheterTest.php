<?php

namespace Tests\Feature\Micromarche;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Caisse\GestionConsos;
use App\Domaines\Caisse\Produit;
use App\Domaines\Pians\Pians;
use App\Domaines\Reglages\Reglages;
use App\Domaines\Stock\Stock;
use App\Livewire\Micromarche\Acheter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * L'écran du micromarché sur le téléphone du PG : scan, panier, achat,
 * ticket et annulation d'un appui.
 */
class EcranAcheterTest extends TestCase
{
    use RefreshDatabase;

    private Pians $bar;

    private Pg $pg;

    private Produit $barre;

    private Produit $biere;

    private Produit $pomme;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bar = Pians::factory()->create(['nom' => 'micromarché', 'libre_service' => true, 'a_une_caisse' => false]);
        $this->barre = Produit::factory()->create(['pians_id' => $this->bar->id, 'nom' => 'Barre', 'prix_centimes' => 100]);
        $this->biere = Produit::factory()->alcoolisee()->create(['pians_id' => $this->bar->id, 'nom' => 'Bière', 'prix_centimes' => 200]);
        $this->pomme = Produit::factory()->create(['pians_id' => $this->bar->id, 'nom' => 'Pomme', 'prix_centimes' => 50]);

        $gestionnaire = Pg::factory()->create();
        $stock = app(Stock::class);
        $article = $stock->enregistrerArticle($this->bar, $gestionnaire, ['nom' => 'Barre céréales']);
        app(GestionConsos::class)->definirComposition($this->barre, [$article->id => 1], $gestionnaire);
        $stock->definirCode($article->conditionnements()->first(), '2000000000017');

        $this->pg = Pg::factory()->create();
        $journal = app(Journal::class);
        $journal->ouvrirCompte(Entite::Asso, $this->pg->id);
        $journal->enregistrer(new NouvelleEcriture(Entite::Asso, $this->pg->id, TypeMouvement::RechargeCb, 2000, Canal::Prestataire));
        $this->actingAs($this->pg);
    }

    private function solde(): int
    {
        return app(Journal::class)->solde(Entite::Asso, $this->pg->id);
    }

    public function test_la_page_est_reservee_aux_pg_connectes_et_propose_la_camera(): void
    {
        auth()->logout();
        $this->get('/micromarche')->assertRedirect('/login');

        $this->actingAs($this->pg)->get('/micromarche')
            ->assertOk()
            ->assertSee('scanCamera', false)
            ->assertSee('Micromarché')
            ->assertSee('20,00');
    }

    public function test_le_menu_montre_le_micromarche_seulement_s_il_existe(): void
    {
        $this->get('/accueil')->assertSee('data-test="menu-micromarche"', false);

        $this->bar->update(['libre_service' => false]);
        $this->get('/accueil')->assertDontSee('data-test="menu-micromarche"', false);
        Livewire::test(Acheter::class)->assertSee('pas encore ouvert');
    }

    public function test_scanner_un_code_ajoute_l_article_et_le_meme_code_deux_fois_fait_deux(): void
    {
        Livewire::test(Acheter::class)
            ->call('scanner', '2000000000017')
            ->call('scanner', '2000000000017')
            ->assertSet('panier', [$this->barre->id => 2])
            ->assertSee('Dans le panier : Barre.')
            ->assertSeeHtml('data-test="total"')
            ->assertSee('2,00');
    }

    public function test_un_code_inconnu_dit_quoi_faire_et_ne_met_rien_dans_le_panier(): void
    {
        Livewire::test(Acheter::class)
            ->call('scanner', '123456')
            ->assertSet('panier', [])
            ->assertSee('Article inconnu');
    }

    public function test_les_tuiles_ajoutent_et_la_recherche_filtre(): void
    {
        Livewire::test(Acheter::class)
            ->set('recherche', 'pom')
            ->assertSee('Pomme')
            ->assertDontSee('Bière')
            ->call('ajouter', $this->pomme->id)
            ->assertSet('panier', [$this->pomme->id => 1]);
    }

    public function test_plus_moins_retirer_et_vider(): void
    {
        Livewire::test(Acheter::class)
            ->call('ajouter', $this->barre->id)
            ->call('plus', $this->barre->id)
            ->assertSet('panier', [$this->barre->id => 2])
            ->call('moins', $this->barre->id)
            ->assertSet('panier', [$this->barre->id => 1])
            ->call('moins', $this->barre->id)
            ->assertSet('panier', [])
            ->call('ajouter', $this->pomme->id)
            ->call('retirer', $this->pomme->id)
            ->assertSet('panier', [])
            ->call('ajouter', $this->pomme->id)
            ->call('vider')
            ->assertSet('panier', []);
    }

    public function test_un_article_d_un_autre_bar_ne_s_ajoute_pas(): void
    {
        $ailleurs = Produit::factory()->create(['nom' => 'Ailleurs']);

        Livewire::test(Acheter::class)
            ->call('ajouter', $ailleurs->id)
            ->assertSet('panier', []);
    }

    public function test_le_panier_ne_se_modifie_pas_depuis_le_navigateur(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::test(Acheter::class)->set('panier', [$this->barre->id => 99]);
    }

    public function test_acheter_debite_montre_le_ticket_et_vide_le_panier(): void
    {
        Livewire::test(Acheter::class)
            ->call('ajouter', $this->barre->id)
            ->call('ajouter', $this->pomme->id)
            ->call('acheter')
            ->assertSet('panier', [])
            ->assertSee('Achat enregistré')
            ->assertSee('Micromarché : 2 articles')
            ->assertSee('1,50')
            ->assertSee('18,50')
            ->assertSeeHtml('data-test="annuler-achat"');

        $this->assertSame(1850, $this->solde());
    }

    public function test_un_double_appui_sur_acheter_ne_debite_qu_une_fois(): void
    {
        Livewire::test(Acheter::class)
            ->call('ajouter', $this->barre->id)
            ->call('acheter')
            ->call('acheter')
            ->assertSee('Achat enregistré')
            ->assertDontSee('panier est vide');

        $this->assertSame(1900, $this->solde());
    }

    public function test_annuler_pendant_le_delai_recredite_puis_trop_tard_renvoie_vers_la_contestation(): void
    {
        $ecran = Livewire::test(Acheter::class)
            ->call('ajouter', $this->barre->id)
            ->call('acheter');
        $this->assertSame(1900, $this->solde());

        $ecran->call('annulerAchat')->assertSee('Achat annulé');
        $this->assertSame(2000, $this->solde());

        // Un autre achat, annulé trop tard.
        $ecran->call('nouvelAchat')->call('ajouter', $this->barre->id)->call('acheter');
        $this->travel(Reglages::valeur('micromarche.annulation_secondes') + 5)->seconds();
        $ecran->call('annulerAchat')->assertSee('Mes buquages');
        $this->travelBack();
        $this->assertSame(1900, $this->solde());
    }

    public function test_un_compte_sans_alcool_ne_peut_pas_ajouter_d_alcool(): void
    {
        $this->pg->update(['avec_alcool' => false]);

        Livewire::test(Acheter::class)
            ->call('ajouter', $this->biere->id)
            ->assertSet('panier', [])
            ->assertSee('Article refusé pour ce compte')
            ->assertSee('Refusé');
    }

    public function test_un_achat_refuse_affiche_la_raison_et_garde_le_panier(): void
    {
        Reglages::definir('micromarche.plafond_achat_centimes', 100, null);

        Livewire::test(Acheter::class)
            ->call('ajouter', $this->barre->id)
            ->call('ajouter', $this->pomme->id)
            ->call('acheter')
            ->assertSee('trop élevé')
            ->assertSet('panier', [$this->barre->id => 1, $this->pomme->id => 1]);

        $this->assertSame(2000, $this->solde());
    }

    public function test_ferme_un_compte_zk_ou_sans_compte_voit_une_explication(): void
    {
        Reglages::definir('micromarche.ouvert', 0, null);
        Livewire::test(Acheter::class)->assertSee('fermé pour le moment')->assertDontSeeHtml('data-test="scan"');
        Reglages::definir('micromarche.ouvert', 1, null);

        $this->pg->update(['zk_asso' => true]);
        Livewire::test(Acheter::class)->assertSee('Tu ne peux pas acheter ici')->assertDontSeeHtml('data-test="scan"');
    }

    public function test_pas_de_quantite_absurde(): void
    {
        $ecran = Livewire::test(Acheter::class);
        for ($i = 0; $i < 22; $i++) {
            $ecran->call('ajouter', $this->pomme->id);
        }

        $ecran->assertSet('panier', [$this->pomme->id => 20])->assertSee('c’est le maximum');
    }

    public function test_un_prix_change_pendant_le_panier_ne_debite_pas_sans_le_dire(): void
    {
        $ecran = Livewire::test(Acheter::class)->call('ajouter', $this->barre->id);
        $this->barre->update(['prix_centimes' => 500]);

        $ecran->call('acheter')->assertSee('prix a changé')->assertSet('ticket', null);
        $this->assertSame(2000, $this->solde());

        $ecran->call('acheter');
        $this->assertSame(1500, $this->solde());
    }

    public function test_un_article_retire_de_la_vente_sort_du_panier_au_lieu_de_bloquer_l_achat(): void
    {
        $ecran = Livewire::test(Acheter::class)->call('ajouter', $this->barre->id);
        $this->barre->update(['actif' => false]);

        // Il ne restait plus rien à voir, ni de bouton « Vider », et tout achat suivant était refusé.
        $ecran->call('ajouter', $this->pomme->id)->assertSet('panier', [$this->pomme->id => 1])->call('acheter');
        $this->assertSame(1950, $this->solde());
    }
}
