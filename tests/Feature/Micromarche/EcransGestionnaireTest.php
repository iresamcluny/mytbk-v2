<?php

namespace Tests\Feature\Micromarche;

use App\Domaines\Amphis\Horloge;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Caisse\GestionConsos;
use App\Domaines\Caisse\Produit;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Permission;
use App\Domaines\Harpags\ExportsCompta;
use App\Domaines\Micromarche\Micromarche;
use App\Domaines\Pians\Pians;
use App\Domaines\Stock\Stock;
use App\Livewire\Micromarche\CodesImprimes;
use App\Livewire\Micromarche\Suivi;
use App\Livewire\Service\Tableau;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Les écrans du gestionnaire du micromarché (suivi des écarts, codes à
 * imprimer) et l'export compta des ventes du micromarché.
 */
class EcransGestionnaireTest extends TestCase
{
    use RefreshDatabase;

    private Pians $bar;

    private Pg $gestionnaire;

    private Produit $barre;

    private Produit $pomme;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bar = Pians::factory()->create(['nom' => 'micromarché', 'libre_service' => true, 'a_une_caisse' => false]);
        $this->gestionnaire = Pg::factory()->create();

        $stock = app(Stock::class);
        $article = $stock->enregistrerArticle($this->bar, $this->gestionnaire, ['nom' => 'Barre céréales']);
        $stock->definirCode($article->conditionnements()->first(), '2000000000017');
        $this->barre = Produit::factory()->create(['pians_id' => $this->bar->id, 'nom' => 'Barre', 'prix_centimes' => 100]);
        app(GestionConsos::class)->definirComposition($this->barre, [$article->id => 1], $this->gestionnaire);
        $this->pomme = Produit::factory()->create(['pians_id' => $this->bar->id, 'nom' => 'Pomme', 'prix_centimes' => 50]);
    }

    private function enModeService(Pg $pg): void
    {
        $this->actingAs($pg)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $pg->id)->value('id')]);
    }

    private function gestionnaireAvec(array $permissions, ?Pians $bar = null): void
    {
        $this->donnerRole($this->gestionnaire, $permissions, $bar ?? $this->bar);
        $this->enModeService($this->gestionnaire);
    }

    public function test_le_suivi_montre_les_ventes_et_les_ecarts(): void
    {
        $this->gestionnaireAvec([Permission::GererStock, Permission::GererProduits]);

        $acheteur = Pg::factory()->create();
        $journal = app(Journal::class);
        $journal->ouvrirCompte(Entite::Asso, $acheteur->id);
        $journal->enregistrer(new NouvelleEcriture(Entite::Asso, $acheteur->id, TypeMouvement::RechargeCb, 3000, Canal::Prestataire));
        app(Micromarche::class)->acheter($acheteur, [['id' => $this->barre->id, 'qte' => 3]], (string) Str::uuid());

        $article = $this->barre->articles()->first();
        $stock = app(Stock::class);
        $stock->recevoir($this->bar, $this->gestionnaire, [['conditionnement_id' => $article->conditionnements()->first()->id, 'nombre' => 20]]);
        $stock->inventorier($this->bar, $this->gestionnaire, [$article->id => 10]); // théorique 17, compté 10

        Livewire::test(Suivi::class)
            ->assertSee('Suivi du micromarché')
            ->assertSee('3,00 €')
            ->assertSeeHtml('data-test="releve"')
            ->assertSeeHtml('data-test="alerte-ecart"')
            ->assertSeeHtml('data-test="lien-codes"')
            ->assertSee('7');
    }

    public function test_sans_inventaire_le_suivi_explique_quoi_faire(): void
    {
        $this->gestionnaireAvec([Permission::GererStock]);

        Livewire::test(Suivi::class)
            ->assertSee('Pas encore d’inventaire')
            ->assertDontSeeHtml('data-test="lien-codes"');
    }

    public function test_le_suivi_demande_la_permission_stock_et_un_pians_en_libre_service(): void
    {
        $this->gestionnaireAvec([Permission::GererProduits]);
        Livewire::test(Suivi::class)->assertForbidden();

        $autreGestionnaire = Pg::factory()->create();
        $bb = Pians::factory()->create(['nom' => 'bb']);
        $this->donnerRole($autreGestionnaire, [Permission::GererStock, Permission::GererProduits], $bb);
        $this->enModeService($autreGestionnaire);
        Livewire::test(Suivi::class)->assertForbidden();
        Livewire::test(CodesImprimes::class)->assertForbidden();
    }

    public function test_le_suivi_est_ferme_au_pg_hors_mode_service(): void
    {
        $this->actingAs($this->gestionnaire);
        Livewire::test(Suivi::class)->assertForbidden();
    }

    public function test_la_page_des_codes_liste_les_articles_sans_code_barres_avec_leur_code(): void
    {
        $this->gestionnaireAvec([Permission::GererProduits]);

        Livewire::test(CodesImprimes::class)
            ->assertSee('Pomme')
            ->assertSee('MMK-'.$this->pomme->id)
            ->assertSeeHtml('aria-label="Code-barres MMK-'.$this->pomme->id.'"')
            ->assertSeeHtml('data-test="imprimer"')
            // La barre a un code-barres : pas besoin de l'imprimer.
            ->assertDontSee('MMK-'.$this->barre->id)
            ->set('tout', true)
            ->assertSee('MMK-'.$this->barre->id);
    }

    public function test_un_code_imprime_se_scanne_comme_les_autres(): void
    {
        $this->gestionnaireAvec([Permission::GererProduits]);

        $texte = Livewire::test(CodesImprimes::class)->html();
        preg_match('/MMK-\d+/', $texte, $m);

        $this->assertSame($this->pomme->id, app(Micromarche::class)->parCode($this->bar, $m[0])->id);
    }

    public function test_le_tableau_du_mode_service_propose_le_suivi_au_gestionnaire(): void
    {
        $this->gestionnaireAvec([Permission::GererStock]);

        Livewire::test(Tableau::class)->assertSeeHtml('data-test="ouvrir-suivi-micromarche"');
        $this->get('/accueil')->assertDontSee('menu-micromarche');
        $this->get('/service/micromarche')->assertOk()->assertSee('menu-suivi-micromarche', false);
    }

    public function test_le_tableau_ne_propose_pas_le_suivi_pour_un_bar_ordinaire(): void
    {
        $bb = Pians::factory()->create(['nom' => 'bb']);
        $this->gestionnaireAvec([Permission::GererStock], $bb);

        Livewire::test(Tableau::class)->assertDontSeeHtml('data-test="ouvrir-suivi-micromarche"');
    }

    public function test_l_export_compta_compte_les_ventes_du_micromarche_et_leurs_annulations(): void
    {
        $acheteur = Pg::factory()->create();
        $journal = app(Journal::class);
        $journal->ouvrirCompte(Entite::Asso, $acheteur->id);
        $journal->enregistrer(new NouvelleEcriture(Entite::Asso, $acheteur->id, TypeMouvement::RechargeCb, 3000, Canal::Prestataire));
        $micromarche = app(Micromarche::class);
        $micromarche->acheter($acheteur, [['id' => $this->barre->id, 'qte' => 2]], (string) Str::uuid());
        $annule = $micromarche->acheter($acheteur, [['id' => $this->barre->id, 'qte' => 1]], (string) Str::uuid());
        $micromarche->annuler($annule, $acheteur);

        $exports = app(ExportsCompta::class);
        $bilan = $exports->bilanParService(Entite::Asso, Horloge::local(now())->startOfDay(), Horloge::local(now())->endOfDay(), null, ExportsCompta::SOURCE_CAISSE);

        $this->assertSame(['micromarché'], $bilan->pluck('service')->all());
        $this->assertSame([300, 100, 200], [$bilan[0]['buque'], $bilan[0]['annule'], $bilan[0]['net']]);

        $csv = $exports->mouvementsCsv(Entite::Asso, Horloge::local(now())->startOfDay(), Horloge::local(now())->endOfDay(), null, ExportsCompta::SOURCE_CAISSE);
        $this->assertStringContainsString('Micromarché', $csv);
        // Pas dans l'export des seuls buquages harpag's.
        $this->assertCount(0, $exports->bilanParService(Entite::Asso, Horloge::local(now())->startOfDay(), Horloge::local(now())->endOfDay()));
    }
}
