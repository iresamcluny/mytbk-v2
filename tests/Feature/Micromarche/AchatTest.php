<?php

namespace Tests\Feature\Micromarche;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Caisse\GestionConsos;
use App\Domaines\Caisse\Produit;
use App\Domaines\Contestations\Contestations;
use App\Domaines\Droits\Permission;
use App\Domaines\Micromarche\AchatRefuse;
use App\Domaines\Micromarche\Micromarche;
use App\Domaines\Pians\Pians;
use App\Domaines\Reglages\Reglages;
use App\Domaines\Sondages\Sondage;
use App\Domaines\Sondages\Sondages;
use App\Domaines\Stock\ArticleStock;
use App\Domaines\Stock\Stock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Acheter au micromarché (§ 5 ter) : les règles propres au libre-service,
 * puis le journal comptable et le stock.
 */
class AchatTest extends TestCase
{
    use RefreshDatabase;

    private Journal $journal;

    private Micromarche $micromarche;

    private Pians $bar;

    private Pg $pg;

    private Produit $barre;

    private Produit $biere;

    private ArticleStock $articleBarre;

    protected function setUp(): void
    {
        parent::setUp();
        $this->journal = app(Journal::class);
        $this->micromarche = app(Micromarche::class);

        $this->bar = Pians::factory()->create(['nom' => 'micromarché', 'a_une_caisse' => false, 'libre_service' => true]);
        $this->barre = Produit::factory()->create(['pians_id' => $this->bar->id, 'nom' => 'Barre', 'prix_centimes' => 100]);
        $this->biere = Produit::factory()->alcoolisee()->create(['pians_id' => $this->bar->id, 'nom' => 'Bière', 'prix_centimes' => 200]);

        $gestionnaire = Pg::factory()->create();
        $stock = app(Stock::class);
        $this->articleBarre = $stock->enregistrerArticle($this->bar, $gestionnaire, ['nom' => 'Barre céréales', 'unite' => 'barre']);
        app(GestionConsos::class)->definirComposition($this->barre, [$this->articleBarre->id => 1], $gestionnaire);
        $unite = $this->articleBarre->conditionnements()->first();
        $stock->definirCode($unite, '2000000000017');
        $carton = $stock->ajouterConditionnement($this->articleBarre, 'Carton de 20', 20, '2000000000024');
        $stock->recevoir($this->bar, $gestionnaire, [['conditionnement_id' => $carton->id, 'nombre' => 1]]);

        $this->pg = Pg::factory()->create();
        $this->journal->ouvrirCompte(Entite::Asso, $this->pg->id);
        $this->crediter(2000);
    }

    private function crediter(int $centimes, ?Pg $pg = null): void
    {
        $this->journal->enregistrer(new NouvelleEcriture(Entite::Asso, ($pg ?? $this->pg)->id, TypeMouvement::RechargeCb, $centimes, Canal::Prestataire));
    }

    /** @param list<array{id: int, qte: int}> $panier */
    private function acheter(array $panier, ?Pg $pg = null, ?string $uuid = null): Mouvement
    {
        return $this->micromarche->acheter($pg ?? $this->pg, $panier, $uuid ?? (string) Str::uuid());
    }

    private function refus(array $panier, string $extrait, ?Pg $pg = null): void
    {
        try {
            $this->acheter($panier, $pg);
            $this->fail('L’achat aurait dû être refusé.');
        } catch (AchatRefuse $e) {
            $this->assertStringContainsString($extrait, $e->getMessage());
        }
    }

    public function test_le_micromarche_est_le_pians_en_libre_service(): void
    {
        $this->assertSame($this->bar->id, $this->micromarche->bar()->id);
        Pians::factory()->create(['libre_service' => false]);
        $this->bar->update(['actif' => false]);
        $this->assertNull($this->micromarche->bar());
    }

    public function test_un_achat_debite_le_pg_ecrit_les_lignes_et_decompte_le_stock(): void
    {
        $achat = $this->acheter([['id' => $this->barre->id, 'qte' => 3]]);

        $this->assertSame(-300, $achat->montant_centimes);
        $this->assertSame(Canal::Micromarche, $achat->canal);
        $this->assertSame($this->pg->id, $achat->operateur_pg_id);
        $this->assertSame($this->bar->id, $achat->pians_id);
        $this->assertSame('Micromarché : 3 articles', $achat->motif);
        $this->assertSame(1700, $this->journal->solde(Entite::Asso, $this->pg->id));
        $this->assertSame(1, $achat->lignes()->count());
        $this->assertSame(17, app(Stock::class)->quantite($this->articleBarre));
    }

    public function test_le_meme_uuid_ne_debite_qu_une_fois(): void
    {
        $uuid = (string) Str::uuid();
        $premier = $this->acheter([['id' => $this->barre->id, 'qte' => 1]], uuid: $uuid);
        $second = $this->acheter([['id' => $this->barre->id, 'qte' => 1]], uuid: $uuid);

        $this->assertSame($premier->id, $second->id);
        $this->assertSame(1900, $this->journal->solde(Entite::Asso, $this->pg->id));
        $this->assertSame(19, app(Stock::class)->quantite($this->articleBarre));
    }

    public function test_les_quantites_du_meme_article_se_regroupent(): void
    {
        $achat = $this->acheter([['id' => $this->barre->id, 'qte' => 1], ['id' => $this->barre->id, 'qte' => 2], ['id' => 0, 'qte' => 5]]);

        $this->assertSame(-300, $achat->montant_centimes);
        $this->assertSame(3, (int) $achat->lignes()->sum('quantite'));
    }

    public function test_un_panier_vide_ou_un_article_qui_n_est_pas_du_micromarche_est_refuse(): void
    {
        $this->refus([], 'panier est vide');
        $autre = Produit::factory()->create(['nom' => 'Ailleurs']);
        $this->refus([['id' => $autre->id, 'qte' => 1]], 'plus en vente');
        $this->barre->update(['actif' => false]);
        $this->refus([['id' => $this->barre->id, 'qte' => 1]], 'plus en vente');
        $this->assertSame(2000, $this->journal->solde(Entite::Asso, $this->pg->id));
    }

    public function test_ferme_ou_sans_micromarche_rien_ne_passe(): void
    {
        Reglages::definir('micromarche.ouvert', 0, null);
        $this->refus([['id' => $this->barre->id, 'qte' => 1]], 'fermé');

        Reglages::definir('micromarche.ouvert', 1, null);
        $this->bar->update(['libre_service' => false]);
        $this->refus([['id' => $this->barre->id, 'qte' => 1]], 'pas encore ouvert');
    }

    public function test_un_compte_zk_ou_desactive_ou_sans_compte_est_refuse(): void
    {
        $zk = Pg::factory()->zk()->create();
        $this->journal->ouvrirCompte(Entite::Asso, $zk->id);
        $this->refus([['id' => $this->barre->id, 'qte' => 1]], 'ZK', $zk);

        $desactive = Pg::factory()->etat(EtatCompte::Desactive)->create();
        $this->journal->ouvrirCompte(Entite::Asso, $desactive->id);
        $this->refus([['id' => $this->barre->id, 'qte' => 1]], 'désactivé', $desactive);

        $sansCompte = Pg::factory()->create();
        $this->refus([['id' => $this->barre->id, 'qte' => 1]], 'pas de compte', $sansCompte);
    }

    public function test_pas_d_alcool_pour_un_compte_sans_alcool_mais_le_reste_passe(): void
    {
        $this->pg->update(['avec_alcool' => false]);

        $this->refus([['id' => $this->barre->id, 'qte' => 1], ['id' => $this->biere->id, 'qte' => 1]], 'Bière');
        $this->assertSame(2000, $this->journal->solde(Entite::Asso, $this->pg->id));

        $this->acheter([['id' => $this->barre->id, 'qte' => 1]]);
        $this->assertSame(1900, $this->journal->solde(Entite::Asso, $this->pg->id));
    }

    public function test_le_decouvert_est_respecte_par_le_journal(): void
    {
        $pauvre = Pg::factory()->create();
        $this->journal->ouvrirCompte(Entite::Asso, $pauvre->id);
        Reglages::definir('micromarche.plafond_achat_centimes', 20000, null);
        Reglages::definir('micromarche.plafond_jour_centimes', 50000, null);

        // 60 articles à 1 € = 60 € : au-delà de −50 € de découvert.
        $this->refus([['id' => $this->barre->id, 'qte' => 60]], 'Solde insuffisant', $pauvre);
        // 50 € : le découvert maximum passe.
        $this->acheter([['id' => $this->barre->id, 'qte' => 50]], $pauvre);
        $this->assertSame(-5000, $this->journal->solde(Entite::Asso, $pauvre->id));
    }

    public function test_le_mode_absence_bloque_l_achat(): void
    {
        $this->journal->changerModeAbsence(Entite::Asso, $this->pg->id, true);
        $this->refus([['id' => $this->barre->id, 'qte' => 1]], 'mode absence');
    }

    public function test_plafond_par_achat(): void
    {
        Reglages::definir('micromarche.plafond_achat_centimes', 500, null);

        $this->acheter([['id' => $this->barre->id, 'qte' => 5]]);
        $this->refus([['id' => $this->barre->id, 'qte' => 6]], 'trop élevé');
    }

    public function test_plafond_par_jour_et_les_achats_annules_ne_comptent_pas(): void
    {
        Reglages::definir('micromarche.plafond_achat_centimes', 1000, null);
        Reglages::definir('micromarche.plafond_jour_centimes', 1200, null);

        $premier = $this->acheter([['id' => $this->barre->id, 'qte' => 10]]);
        $this->assertSame(1000, $this->micromarche->acheteAujourdhui($this->bar, $this->pg));
        $this->refus([['id' => $this->barre->id, 'qte' => 3]], 'plafond du jour');
        $this->acheter([['id' => $this->barre->id, 'qte' => 2]]);

        // Hier, ça ne compte pas pour aujourd'hui.
        $this->travel(1)->days();
        $this->assertSame(0, $this->micromarche->acheteAujourdhui($this->bar, $this->pg));
        $this->travelBack();

        // Annuler le premier achat rend la place.
        $this->micromarche->annuler($premier, $this->pg);
        $this->assertSame(200, $this->micromarche->acheteAujourdhui($this->bar, $this->pg));
        $this->assertSame(1000, $this->micromarche->resteDuJour($this->bar, $this->pg));
    }

    public function test_le_jour_du_plafond_change_a_minuit_a_l_heure_de_l_ecole(): void
    {
        Reglages::definir('micromarche.plafond_achat_centimes', 1000, null);
        Reglages::definir('micromarche.plafond_jour_centimes', 1200, null);

        // 22 h 30 UTC = 23 h 30 à Paris le 14 décembre : un achat du jour.
        Carbon::setTestNow(Carbon::parse('2026-12-14 22:30:00', 'UTC'));
        $this->acheter([['id' => $this->barre->id, 'qte' => 10]]);
        $this->assertSame(1000, $this->micromarche->acheteAujourdhui($this->bar, $this->pg));

        // 23 h 10 UTC = 00 h 10 à Paris : un nouveau jour, le plafond repart (la base, elle, est encore au 14 en UTC).
        Carbon::setTestNow(Carbon::parse('2026-12-14 23:10:00', 'UTC'));
        $this->assertSame(0, $this->micromarche->acheteAujourdhui($this->bar, $this->pg));
        Carbon::setTestNow();
    }

    public function test_annuler_pendant_le_delai_rembourse_et_remet_en_stock(): void
    {
        $achat = $this->acheter([['id' => $this->barre->id, 'qte' => 2]]);
        $this->assertSame(18, app(Stock::class)->quantite($this->articleBarre));

        $annulation = $this->micromarche->annuler($achat, $this->pg);

        $this->assertSame(TypeMouvement::Annulation, $annulation->type);
        $this->assertSame(200, $annulation->montant_centimes);
        $this->assertSame($achat->id, $annulation->annule_mouvement_id);
        $this->assertSame(2000, $this->journal->solde(Entite::Asso, $this->pg->id));
        $this->assertSame(20, app(Stock::class)->quantite($this->articleBarre));
        // L'achat d'origine n'a pas bougé.
        $this->assertSame(-200, $achat->fresh()->montant_centimes);
    }

    public function test_on_n_annule_pas_deux_fois_ni_apres_le_delai_ni_l_achat_d_un_autre(): void
    {
        $achat = $this->acheter([['id' => $this->barre->id, 'qte' => 1]]);

        $autre = Pg::factory()->create();
        try {
            $this->micromarche->annuler($achat, $autre);
            $this->fail('Un autre PG ne peut pas annuler.');
        } catch (AchatRefuse $e) {
            $this->assertStringContainsString('tes propres achats', $e->getMessage());
        }

        $this->micromarche->annuler($achat, $this->pg);
        try {
            $this->micromarche->annuler($achat, $this->pg);
            $this->fail('Une seule annulation par achat.');
        } catch (AchatRefuse $e) {
            $this->assertStringContainsString('déjà été annulé', $e->getMessage());
        }

        $tard = $this->acheter([['id' => $this->barre->id, 'qte' => 1]]);
        $this->travel(Reglages::valeur('micromarche.annulation_secondes') + 5)->seconds();
        try {
            $this->micromarche->annuler($tard, $this->pg);
            $this->fail('Trop tard pour annuler d’un appui.');
        } catch (AchatRefuse $e) {
            $this->assertStringContainsString('Mes buquages', $e->getMessage());
        }
        $this->travelBack();
        $this->assertSame(1900, $this->journal->solde(Entite::Asso, $this->pg->id));
    }

    public function test_on_n_annule_pas_ici_un_buquage_de_caisse(): void
    {
        $buquage = $this->journal->enregistrer(new NouvelleEcriture(Entite::Asso, $this->pg->id, TypeMouvement::Conso, -100, Canal::Caisse, piansId: $this->bar->id));

        $this->expectException(AchatRefuse::class);
        $this->micromarche->annuler($buquage, $this->pg);
    }

    public function test_les_soldes_restent_egaux_aux_mouvements(): void
    {
        $this->acheter([['id' => $this->barre->id, 'qte' => 3]]);
        $achat = $this->acheter([['id' => $this->barre->id, 'qte' => 1]]);
        $this->micromarche->annuler($achat, $this->pg);

        $this->assertSame([], $this->journal->ecarts(Entite::Asso));
    }

    public function test_un_sondage_obligatoire_clos_bloque_l_achat_jusqu_au_vote(): void
    {
        $sondage = Sondage::factory()->clos()->obligatoire()->create();
        $this->pg->forceFill(['created_at' => now()->subYear()])->save();

        $this->refus([['id' => $this->barre->id, 'qte' => 1]], 'Tu dois voter au sondage « '.$sondage->titre.' »');

        app(Sondages::class)->voter($sondage, $this->pg, [$sondage->choix()->first()->id]);
        $this->assertSame(-100, $this->acheter([['id' => $this->barre->id, 'qte' => 1]])->montant_centimes);
    }

    /** Le total du jour se lit une fois le compte verrouillé, sinon deux achats en même temps passent le plafond. */
    public function test_le_plafond_du_jour_se_lit_sous_verrou(): void
    {
        $requetes = [];
        DB::connection(Entite::Asso->connexion())->listen(function ($q) use (&$requetes) {
            $requetes[] = strtolower($q->sql);
        });

        $this->micromarche->acheter($this->pg, [['id' => $this->barre->id, 'qte' => 1]], (string) Str::uuid());

        $verrou = collect($requetes)->search(fn (string $sql) => str_contains($sql, 'for update'));
        $total = collect($requetes)->search(fn (string $sql) => str_contains($sql, 'sum('));

        $this->assertNotFalse($verrou);
        $this->assertNotFalse($total);
        $this->assertLessThan($total, $verrou);
    }

    public function test_accepter_la_contestation_d_un_achat_remet_le_stock(): void
    {
        $tresorier = Pg::factory()->create();
        $this->donnerRole($tresorier, [Permission::Tresorerie])->update(['entite' => Entite::Asso]);
        $avant = app(Stock::class)->quantite($this->articleBarre);
        $achat = $this->acheter([['id' => $this->barre->id, 'qte' => 3]]);
        $this->assertEquals($avant - 3, app(Stock::class)->quantite($this->articleBarre));

        $contestations = app(Contestations::class);
        $c = $contestations->contester($this->pg, Entite::Asso, $achat->id, 'Je n’ai rien pris');
        $contestations->accepter($tresorier, $c);

        $this->assertEquals($avant, app(Stock::class)->quantite($this->articleBarre));
        $this->assertSame(2000, $this->journal->solde(Entite::Asso, $this->pg->id));
    }
}
