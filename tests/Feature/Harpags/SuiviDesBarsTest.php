<?php

namespace Tests\Feature\Harpags;

use App\Domaines\Amphis\Horloge;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Boutique\BoutiqueArticle;
use App\Domaines\Caisse\Buqueur;
use App\Domaines\Caisse\Produit;
use App\Domaines\Caisse\VenteHorsLigne;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Permission;
use App\Domaines\Droits\Role;
use App\Domaines\Harpags\ListesDeBuquage;
use App\Domaines\Harpags\SuiviDesBars;
use App\Domaines\Historique\Historique;
use App\Domaines\Pians\Pians;
use App\Domaines\Stats\StatsDuBar;
use App\Domaines\Stock\ArticleStock;
use App\Domaines\Stock\Stock;
use App\Livewire\Harpags\SuiviDesBars as EcranSuivi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * L'espace des harpag's : ventes, stocks et encours (valeur du stock) de tous les bars de leur
 * entité, jamais ceux de l'autre, et les exports.
 */
class SuiviDesBarsTest extends TestCase
{
    use RefreshDatabase;

    private SuiviDesBars $suivi;

    private Pians $bb;

    private Pians $foys;

    private Pians $barMp;

    private Pg $serveur;

    private Pg $client;

    private string $jour;

    protected function setUp(): void
    {
        parent::setUp();
        $this->suivi = app(SuiviDesBars::class);
        $this->jour = Horloge::aujourdhui();
        $this->bb = Pians::factory()->create(['nom' => 'bb']);
        $this->foys = Pians::factory()->create(['nom' => 'Foys']);
        $this->barMp = Pians::factory()->mp()->create(['nom' => 'Bar du MP']);

        $this->serveur = Pg::factory()->create();
        foreach ([$this->bb, $this->foys, $this->barMp] as $bar) {
            $this->donnerRole($this->serveur, [Permission::Buquer, Permission::GererStock, Permission::SoumettreListeBuquage], $bar);
        }

        $this->client = Pg::factory()->create();
        foreach (Entite::cases() as $entite) {
            app(Journal::class)->ouvrirCompte($entite, $this->client->id);
            app(Journal::class)->enregistrer(new NouvelleEcriture($entite, $this->client->id, TypeMouvement::ApproEspeces, 5000, Canal::Tresorerie));
        }
    }

    private function vendre(Pians $bar, string $nom, int $prix, int $qte, int $volume = 0): Mouvement
    {
        $produit = Produit::where('pians_id', $bar->id)->where('nom', $nom)->first()
            ?? Produit::factory()->create(['pians_id' => $bar->id, 'nom' => $nom, 'prix_centimes' => $prix, 'volume_cl' => $volume ?: null]);

        return app(Buqueur::class)->buquer($bar, $this->client, [['id' => $produit->id, 'qte' => $qte]], $this->serveur, null, (string) Str::uuid());
    }

    /** Un article reçu : $quantite unités pour $prix centimes en tout. */
    private function stocker(Pians $bar, string $nom, int $quantite, int $prix, int $seuil = 0): ArticleStock
    {
        $article = ArticleStock::factory()->create(['pians_id' => $bar->id, 'nom' => $nom, 'seuil_alerte' => $seuil]);
        app(Stock::class)->recevoir($bar, $this->serveur, [
            ['conditionnement_id' => $article->conditionnements()->first()->id, 'nombre' => $quantite, 'prix_centimes' => $prix],
        ]);

        return $article;
    }

    private function serie(Entite $entite = Entite::Asso, array $permissions = [Permission::SuivreLesBars]): Role
    {
        $harpags = Pg::factory()->create();
        $role = $this->donnerRole($harpags, $permissions);
        $role->update(['entite' => $entite]);
        $this->actingAs($harpags)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $harpags->id)->value('id')]);

        return $role;
    }

    // --- Ventes ---------------------------------------------------------------

    public function test_les_ventes_de_tous_les_bars_sont_celles_de_leurs_stats(): void
    {
        $this->vendre($this->bb, 'Pinte', 300, 2, 50);
        $this->vendre($this->bb, 'Pinte', 300, 1, 50);
        $this->vendre($this->foys, 'Chips', 100, 4);
        $annulee = $this->vendre($this->foys, 'Chips', 100, 9);
        app(Buqueur::class)->annuler($annulee, $this->serveur);

        $parBar = $this->suivi->parBar(Entite::Asso, $this->jour, $this->jour)->keyBy(fn ($l) => $l['bar']->nom);

        $this->assertSame([2, 900, 150], [$parBar['bb']['buquages'], $parBar['bb']['centimes'], $parBar['bb']['centilitres']]);
        $this->assertSame([1, 400, 0], [$parBar['Foys']['buquages'], $parBar['Foys']['centimes'], $parBar['Foys']['centilitres']]);

        foreach ([$this->bb, $this->foys] as $bar) {
            $stats = app(StatsDuBar::class)->pour($bar, $this->jour, $this->jour);
            $this->assertSame([$stats['buquages'], $stats['centimes'], $stats['centilitres']], [$parBar[$bar->nom]['buquages'], $parBar[$bar->nom]['centimes'], $parBar[$bar->nom]['centilitres']]);
        }
    }

    public function test_les_ventes_se_lisent_par_conso_et_hors_periode_il_n_y_a_rien(): void
    {
        $this->vendre($this->bb, 'Chips', 100, 1);
        $this->vendre($this->bb, 'Pinte', 300, 2, 50);

        $ventes = $this->suivi->ventes(Entite::Asso, $this->jour, $this->jour);
        $this->assertSame(['Pinte', 'Chips'], $ventes->pluck('libelle')->all());
        $this->assertSame([2, 600, 100], [$ventes[0]['quantite'], $ventes[0]['centimes'], $ventes[0]['centilitres']]);

        $this->assertCount(0, $this->suivi->ventes(Entite::Asso, $this->jour, $this->jour, $this->foys));
        $this->assertCount(0, $this->suivi->ventes(Entite::Asso, '2020-01-01', '2020-01-02'));
    }

    public function test_une_entite_ne_voit_jamais_les_bars_de_l_autre(): void
    {
        $this->vendre($this->bb, 'Pinte', 300, 1);
        $this->vendre($this->barMp, 'Verre MP', 200, 1);
        $this->stocker($this->barMp, 'Bouteille MP', 10, 1000);

        $this->assertSame(['Pinte'], $this->suivi->ventes(Entite::Asso, $this->jour, $this->jour)->pluck('libelle')->all());
        $this->assertCount(0, $this->suivi->stocks(Entite::Asso));
        $this->assertSame(['Verre MP'], $this->suivi->ventes(Entite::Mp, $this->jour, $this->jour)->pluck('libelle')->all());
        $this->assertSame(1000, $this->suivi->parBar(Entite::Mp, $this->jour, $this->jour)->sum('stockCentimes'));
    }

    public function test_un_bar_supprime_garde_ses_ventes_mais_pas_son_stock(): void
    {
        $this->vendre($this->foys, 'Chips', 100, 1);
        $this->stocker($this->foys, 'Paquet', 10, 1000);
        $jamaisServi = Pians::factory()->create(['nom' => 'Vieux bar', 'actif' => false]);
        $this->foys->update(['actif' => false]);

        $parBar = $this->suivi->parBar(Entite::Asso, $this->jour, $this->jour)->keyBy(fn ($l) => $l['bar']->nom);
        $this->assertSame(100, $parBar['Foys']['centimes']);
        $this->assertSame(0, $parBar['Foys']['stockCentimes']);
        $this->assertFalse($parBar->has($jamaisServi->nom));
    }

    // --- Stocks -----------------------------------------------------------------

    public function test_les_stocks_de_tous_les_bars_comme_chez_eux(): void
    {
        $this->stocker($this->bb, 'Kro', 10, 1000, seuil: 20);
        $this->stocker($this->foys, 'Coca', 4, 200);

        $stocks = $this->suivi->stocks(Entite::Asso)->sortBy(fn ($l) => mb_strtolower($l['bar']->nom))->values();

        $this->assertSame([10, 100, 1000, true], [$stocks[0]['quantite'], $stocks[0]['prixAchat'], $stocks[0]['valeur'], $stocks[0]['alerte']]);
        $this->assertSame(['bb', 'Foys'], $stocks->map(fn ($l) => $l['bar']->nom)->all());
        $this->assertSame(app(Stock::class)->etat($this->foys)->pluck('valeur')->all(), $this->suivi->stocks(Entite::Asso, $this->foys)->pluck('valeur')->all());

        $ligne = $this->suivi->parBar(Entite::Asso, $this->jour, $this->jour)->firstWhere('bar.id', $this->bb->id);
        $this->assertSame([1000, 1], [$ligne['stockCentimes'], $ligne['aRacheter']]);
    }

    public function test_les_articles_de_l_e_boutique_sont_dans_les_stocks_sans_valeur(): void
    {
        BoutiqueArticle::create(['pians_id' => $this->foys->id, 'nom' => 'Pull', 'prix_centimes' => 2500, 'stock' => 7]);
        BoutiqueArticle::create(['pians_id' => $this->foys->id, 'nom' => 'Vieux pull', 'prix_centimes' => 2500, 'stock' => 3, 'actif' => false]);

        $stocks = $this->suivi->stocks(Entite::Asso);
        $this->assertSame([['Pull (e-boutique)', 7, null, 0]], $stocks->map(fn ($l) => [$l['nom'], $l['quantite'], $l['prixAchat'], $l['valeur']])->all());
        $this->assertStringContainsString('"Foys";"Pull (e-boutique)";"7";"article";"";"";"";"0,00"', $this->suivi->csvStocks(Entite::Asso));
    }

    public function test_le_nombre_de_requetes_ne_depend_pas_du_nombre_de_bars(): void
    {
        $compter = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->suivi->parBar(Entite::Asso, $this->jour, $this->jour);
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $this->stocker($this->bb, 'Kro', 10, 1000);
        $avant = $compter();
        foreach (range(1, 5) as $i) {
            $this->stocker(Pians::factory()->create(['nom' => "Bar $i"]), "Article $i", 5, 500);
        }

        $this->assertSame($avant, $compter());
    }

    // --- Encours --------------------------------------------------------------------

    public function test_la_situation_du_jour_commence_par_l_encours_du_stock(): void
    {
        $negatss = Pg::factory()->create();
        app(Journal::class)->ouvrirCompte(Entite::Asso, $negatss->id);
        app(Journal::class)->enregistrer(new NouvelleEcriture(Entite::Asso, $negatss->id, TypeMouvement::BuquageService, -700, Canal::Harpags, autoriserSousLeDecouvert: true));

        app(ListesDeBuquage::class)->soumettre($this->serveur, $this->bb, 'Pulls', 1500, [$this->client->id => 2]);
        foreach ([[VenteHorsLigne::REFUSEE, 450], [VenteHorsLigne::ENREGISTREE, 999]] as [$statut, $total]) {
            VenteHorsLigne::create([
                'uuid' => (string) Str::uuid(), 'origine' => VenteHorsLigne::CAISSE, 'entite' => Entite::Asso, 'pians_id' => $this->bb->id,
                'pg_id' => $this->client->id, 'effectue_le' => now(), 'recue_le' => now(), 'lignes' => [], 'total_centimes' => $total, 'statut' => $statut,
            ]);
        }

        $this->stocker($this->bb, 'Kro', 10, 1000);
        $this->stocker($this->foys, 'Coca', 4, 200);
        BoutiqueArticle::create(['pians_id' => $this->foys->id, 'nom' => 'Pull', 'prix_centimes' => 2500, 'stock' => 7]);

        $situation = $this->suivi->situation(Entite::Asso);
        $this->assertSame('stock', array_key_first($situation));
        $this->assertSame([2, 1200], [$situation['stock']['nombre'], $situation['stock']['centimes']]);
        $this->assertSame([1, 5000], [$situation['avoirs']['nombre'], $situation['avoirs']['centimes']]);
        $this->assertSame([1, 700], [$situation['negatss']['nombre'], $situation['negatss']['centimes']]);
        $this->assertSame([1, 3000], [$situation['listes']['nombre'], $situation['listes']['centimes']]);
        $this->assertSame([1, 450], [$situation['horsLigne']['nombre'], $situation['horsLigne']['centimes']]);

        $ligne = $this->suivi->parBar(Entite::Asso, $this->jour, $this->jour)->firstWhere('bar.id', $this->bb->id);
        $this->assertSame([1, 3000, 1, 450], [$ligne['listes'], $ligne['listesCentimes'], $ligne['horsLigne'], $ligne['horsLigneCentimes']]);

        // L'autre entité n'a rien de tout cela.
        $this->assertSame([0, 5000, 0, 0, 0], array_column($this->suivi->situation(Entite::Mp), 'centimes'));
    }

    // --- Exports --------------------------------------------------------------------

    public function test_les_exports_csv(): void
    {
        $this->vendre($this->bb, 'Pinte', 300, 2, 50);
        $this->stocker($this->foys, 'Coca', 4, 200, seuil: 5);

        $bars = $this->suivi->csvParBar(Entite::Asso, $this->jour, $this->jour);
        $this->assertStringContainsString('"bb";"1";"6,00";"1,00";"0,00"', $bars);
        $this->assertStringContainsString('"Total";"1";"6,00";"1,00";"2,00";"1"', $bars);
        $this->assertStringNotContainsString('Bar du MP', $bars);

        $this->assertStringContainsString('"bb";"Pinte";"2";"6,00";"1,00"', $this->suivi->csvVentes(Entite::Asso, $this->jour, $this->jour));
        $this->assertStringContainsString('"Foys";"Coca";"4";"bouteille";"5";"oui";"0,50";"2,00"', $this->suivi->csvStocks(Entite::Asso));
        $this->assertStringContainsString('"Encours (valeur du stock)";"1";"2,00"', $this->suivi->csvSituation(Entite::Asso));
        $this->assertStringContainsString('"Argent des PG";"1";"44,00"', $this->suivi->csvSituation(Entite::Asso));
    }

    // --- Écran ------------------------------------------------------------------------

    public function test_l_ecran_demande_la_permission_et_un_role_lie_a_une_entite(): void
    {
        $this->serie(permissions: [Permission::ExporterCompta]);
        $this->get('/service/harpags/bars')->assertForbidden();
        $this->get('/service')->assertOk()->assertDontSeeHtml('data-test="ouvrir-suivi-bars"');

        $sansEntite = Pg::factory()->create();
        $this->donnerRole($sansEntite, [Permission::SuivreLesBars]);
        $this->actingAs($sansEntite)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $sansEntite->id)->value('id')]);
        $this->get('/service/harpags/bars')->assertForbidden();
    }

    public function test_le_harpags_parcourt_ses_onglets(): void
    {
        $this->vendre($this->bb, 'Pinte', 300, 2, 50);
        $this->stocker($this->foys, 'Coca', 4, 200);
        $this->serie();

        $this->get('/service')->assertOk()->assertSeeHtml('data-test="ouvrir-suivi-bars"')->assertSeeHtml('data-test="menu-suivi-bars"');
        $this->get('/service/harpags/bars')->assertOk()->assertSee('Suivi des bars : Asso')->assertDontSee('Bar du MP')
            ->assertDontSeeHtml('data-test="onglet-micromarche"');

        Livewire::test(EcranSuivi::class)
            ->assertSee('Encours (valeur du stock)')->assertSee('Argent des PG')
            ->call('ouvrir', 'ventes')->assertSee('Pinte')
            ->call('voirLeBar', $this->bb->id)->assertSeeHtml('data-test="stat-montant"')->assertSeeHtml('data-test="grille-heures"')
            ->set('barId', '')
            ->call('ouvrir', 'stocks')->assertSee('Coca')
            ->set('barId', (string) $this->bb->id)->assertSeeHtml('data-test="aucun-stock"')
            ->call('ouvrir', 'n-importe-quoi')->assertSeeHtml('data-test="situation"');
    }

    public function test_changer_l_adresse_n_ouvre_pas_un_bar_de_l_autre_entite(): void
    {
        $this->vendre($this->barMp, 'Verre MP', 200, 1);
        $this->serie();

        Livewire::withQueryParams(['onglet' => 'ventes', 'bar' => (string) $this->barMp->id])->test(EcranSuivi::class)
            ->assertDontSee('Verre MP')->assertDontSee('Bar du MP');
    }

    public function test_une_periode_a_l_envers_est_signalee(): void
    {
        $this->serie();

        Livewire::test(EcranSuivi::class)
            ->set('debut', '2026-12-10')->set('fin', '2026-12-01')->assertSeeHtml('data-test="periode-invalide"')
            ->call('exporter', 'bars')->assertNoFileDownloaded()
            ->set('debut', '')->assertSeeHtml('data-test="periode-invalide"');
    }

    public function test_un_export_se_telecharge_et_se_note(): void
    {
        $this->vendre($this->bb, 'Pinte', 300, 1);
        $this->serie();

        $ecran = Livewire::test(EcranSuivi::class)->set('debut', $this->jour);
        $ecran->call('exporter', 'ventes')->assertFileDownloaded("ventes-asso-{$this->jour}-{$this->jour}.csv");
        $this->assertSame('harpags.export_suivi', Historique::latest('id')->first()->action);
        $ecran->call('exporter', 'stocks')->assertFileDownloaded("stocks-asso-{$this->jour}.csv");
        $ecran->call('exporter', 'situation')->assertFileDownloaded("situation-asso-{$this->jour}.csv");
        $ecran->call('exporter', 'bars')->assertFileDownloaded("bars-asso-{$this->jour}-{$this->jour}.csv");
        $ecran->call('exporter', 'autre')->assertNotFound();
    }

    public function test_l_onglet_micromarche_montre_ses_ecarts_aux_harpags_de_son_entite(): void
    {
        $marche = Pians::factory()->create(['nom' => 'Micromarché', 'libre_service' => true, 'a_une_caisse' => false]);
        $article = $this->stocker($marche, 'Barre céréales', 10, 500);
        app(Stock::class)->inventorier($marche, $this->serveur, [$article->id => 7]);

        $this->serie();
        Livewire::test(EcranSuivi::class)->call('ouvrir', 'micromarche')
            ->assertSeeHtml('data-test="ecarts"')->assertSee('-3 Barre céréales');

        $this->serie(Entite::Mp);
        Livewire::test(EcranSuivi::class)->call('ouvrir', 'micromarche')
            ->assertDontSeeHtml('data-test="ecarts"')->assertSeeHtml('data-test="situation"');
    }
}
