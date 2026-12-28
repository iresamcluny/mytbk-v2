<?php

namespace Tests\Feature\Boutique;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\Montant;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Boutique\Boutique;
use App\Domaines\Boutique\BoutiqueArticle;
use App\Domaines\Boutique\BoutiqueCommande;
use App\Domaines\Boutique\BoutiqueRefusee;
use App\Domaines\Boutique\StatutBoutique;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Permission;
use App\Domaines\Notifications\Avis;
use App\Domaines\Pians\Pians;
use App\Domaines\Reglages\Reglages;
use App\Domaines\Rgpd\ExportDonnees;
use App\Livewire\Boutique\Acheter;
use App\Livewire\Boutique\Catalogue;
use App\Livewire\Boutique\Commandes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * L'e-boutique du C-vis : catalogue, achat payé par buquage, stock,
 * livraison (date estimée et lieu), annulation remboursée, droits.
 */
class BoutiqueTest extends TestCase
{
    use RefreshDatabase;

    private Boutique $boutique;

    private Journal $journal;

    private Pians $cvis;

    private Pg $gestionnaire;

    private Pg $acheteur;

    private BoutiqueArticle $polo;

    private BoutiqueArticle $casquette;

    protected function setUp(): void
    {
        parent::setUp();
        $this->boutique = app(Boutique::class);
        $this->journal = app(Journal::class);

        $this->cvis = Pians::factory()->create(['nom' => 'C-vis', 'a_une_caisse' => false, 'boutique' => true]);
        $this->gestionnaire = Pg::factory()->create();
        $this->donnerRole($this->gestionnaire, [Permission::GererBoutique], $this->cvis, true);
        // La plupart des tests portent sur la boutique fermée : il faut la permission pour acheter.
        Reglages::definir('boutique.ouverte_a_tous', 0, $this->gestionnaire->id);

        $this->polo = $this->boutique->enregistrerArticle($this->cvis, $this->gestionnaire, ['nom' => 'Polo', 'prix_centimes' => 2500, 'stock' => 5]);
        $this->casquette = $this->boutique->enregistrerArticle($this->cvis, $this->gestionnaire, ['nom' => 'Casquette', 'prix_centimes' => 1500, 'stock' => 2]);

        $this->acheteur = Pg::factory()->create();
        $this->donnerRole($this->acheteur, [Permission::AcheterALaBoutique]);
        $this->journal->ouvrirCompte(Entite::Asso, $this->acheteur->id);
        $this->crediter(10000);
    }

    private function crediter(int $centimes): void
    {
        $this->journal->enregistrer(new NouvelleEcriture(Entite::Asso, $this->acheteur->id, TypeMouvement::RechargeCb, $centimes, Canal::Prestataire));
    }

    private function solde(): int
    {
        return (int) $this->journal->solde(Entite::Asso, $this->acheteur->id);
    }

    private function commander(array $lignes, ?Pg $pg = null, ?string $uuid = null): BoutiqueCommande
    {
        return $this->boutique->commander($pg ?? $this->acheteur, $lignes, $uuid ?? (string) Str::uuid());
    }

    private function refus(callable $action, string $extrait): void
    {
        try {
            $action();
            $this->fail('L’action aurait dû être refusée.');
        } catch (BoutiqueRefusee $e) {
            $this->assertStringContainsString($extrait, $e->getMessage());
        }
    }

    public function test_commander_debite_le_compte_et_baisse_le_stock(): void
    {
        $commande = $this->commander([['article_id' => $this->polo->id, 'qte' => 2], ['article_id' => $this->casquette->id, 'qte' => 1]]);

        $this->assertSame(6500, $commande->montant_centimes);
        $this->assertSame(StatutBoutique::ATraiter, $commande->statut);
        $this->assertSame(3500, $this->solde());
        $this->assertSame(3, $this->polo->fresh()->stock);
        $this->assertSame(1, $this->casquette->fresh()->stock);
        $this->assertSame(-6500, $commande->buquage()->montant_centimes);
        $this->assertCount(2, $commande->lignes);
    }

    public function test_le_meme_uuid_ne_debite_qu_une_fois(): void
    {
        $uuid = (string) Str::uuid();
        $a = $this->commander([['article_id' => $this->polo->id, 'qte' => 1]], null, $uuid);
        $b = $this->commander([['article_id' => $this->polo->id, 'qte' => 1]], null, $uuid);

        $this->assertSame($a->id, $b->id);
        $this->assertSame(7500, $this->solde());
        $this->assertSame(4, $this->polo->fresh()->stock);
    }

    public function test_un_article_a_zero_ou_masque_est_invisible_et_refuse(): void
    {
        $this->assertCount(2, $this->boutique->catalogue($this->cvis));

        $this->boutique->fixerLeStock($this->cvis, $this->gestionnaire, $this->casquette, 0);
        $this->assertSame(['Polo'], $this->boutique->catalogue($this->cvis)->pluck('nom')->all());
        $this->refus(fn () => $this->commander([['article_id' => $this->casquette->id, 'qte' => 1]]), 'plus en vente');

        $this->polo->update(['actif' => false]);
        $this->assertCount(0, $this->boutique->catalogue($this->cvis));
        $this->assertCount(2, $this->boutique->catalogueComplet($this->cvis));
    }

    public function test_pas_plus_que_le_stock(): void
    {
        $this->refus(fn () => $this->commander([['article_id' => $this->casquette->id, 'qte' => 3]]), 'Il ne reste que 2');
        $this->assertSame(2, $this->casquette->fresh()->stock);
    }

    public function test_il_faut_la_permission_d_acheter_et_un_compte(): void
    {
        $sansRole = Pg::factory()->create();
        $this->journal->ouvrirCompte(Entite::Asso, $sansRole->id);
        $this->refus(fn () => $this->commander([['article_id' => $this->polo->id, 'qte' => 1]], $sansRole), 'pas accès');

        $sansCompte = Pg::factory()->create();
        $this->donnerRole($sansCompte, [Permission::AcheterALaBoutique]);
        $this->refus(fn () => $this->commander([['article_id' => $this->polo->id, 'qte' => 1]], $sansCompte), 'pas de compte');
    }

    public function test_plafond_et_quantite_maximale(): void
    {
        Reglages::definir('boutique.montant_max_centimes', 2000, null);
        $this->refus(fn () => $this->commander([['article_id' => $this->polo->id, 'qte' => 1]]), 'trop élevée');
        Reglages::definir('boutique.montant_max_centimes', 20000, null);

        $this->polo->update(['stock' => 50]);
        $this->refus(fn () => $this->commander([['article_id' => $this->polo->id, 'qte' => 21]]), 'Pas plus de');
    }

    public function test_module_eteint_ferme_la_boutique(): void
    {
        Reglages::definir('modules.boutique', 0, null);
        $this->assertNull($this->boutique->pians());
        $this->refus(fn () => $this->commander([['article_id' => $this->polo->id, 'qte' => 1]]), 'pas ouverte');
        $this->actingAs($this->acheteur)->get(route('boutique'))->assertNotFound();
    }

    public function test_le_cvis_planifie_puis_livre_et_l_acheteur_est_prevenu(): void
    {
        Notification::fake();
        $commande = $this->commander([['article_id' => $this->polo->id, 'qte' => 1]]);

        $commande = $this->boutique->planifier($commande, $this->gestionnaire, '2026-12-30', 'Hall du foy’s');
        $this->assertSame(StatutBoutique::Planifiee, $commande->statut);
        $this->assertSame('2026-12-30', $commande->livraison_estimee_le->toDateString());
        $this->assertSame('Hall du foy’s', $commande->lieu_livraison);

        $commande = $this->boutique->livrer($commande, $this->gestionnaire);
        $this->assertSame(StatutBoutique::Livree, $commande->statut);
        $this->assertNotNull($commande->livree_le);

        Notification::assertSentToTimes($this->acheteur, Avis::class, 2);
        $this->refus(fn () => $this->boutique->livrer($commande, $this->gestionnaire), 'déjà');
        $this->refus(fn () => $this->boutique->annuler($commande, $this->gestionnaire, 'trop tard'), 'déjà');
    }

    public function test_planifier_demande_un_lieu(): void
    {
        $commande = $this->commander([['article_id' => $this->polo->id, 'qte' => 1]]);
        $this->refus(fn () => $this->boutique->planifier($commande, $this->gestionnaire, '2026-12-30', '  '), 'lieu');
    }

    public function test_seul_le_cvis_gere(): void
    {
        $commande = $this->commander([['article_id' => $this->polo->id, 'qte' => 1]]);
        $intrus = Pg::factory()->create();
        $this->donnerRole($intrus, [Permission::AcheterALaBoutique, Permission::GererBoutique], Pians::factory()->create());

        $this->refus(fn () => $this->boutique->planifier($commande, $this->acheteur, '2026-12-30', 'ici'), 'ne gères pas');
        $this->refus(fn () => $this->boutique->livrer($commande, $intrus), 'ne gères pas');
        $this->refus(fn () => $this->boutique->enregistrerArticle($this->cvis, $intrus, ['nom' => 'X', 'prix_centimes' => 1, 'stock' => 1]), 'ne gères pas');
        $this->refus(fn () => $this->boutique->fixerLeStock($this->cvis, $this->acheteur, $this->polo, 99), 'ne gères pas');
    }

    public function test_annuler_rembourse_et_remet_le_stock(): void
    {
        $commande = $this->commander([['article_id' => $this->polo->id, 'qte' => 2]]);
        $this->assertSame(5000, $this->solde());

        $commande = $this->boutique->annuler($commande, $this->acheteur);
        $this->assertSame(StatutBoutique::Annulee, $commande->statut);
        $this->assertSame(10000, $this->solde());
        $this->assertSame(5, $this->polo->fresh()->stock);
        $this->assertNotNull($commande->remboursement_id);
    }

    public function test_l_acheteur_n_annule_plus_une_fois_la_livraison_planifiee(): void
    {
        $commande = $this->commander([['article_id' => $this->polo->id, 'qte' => 1]]);
        $commande = $this->boutique->planifier($commande, $this->gestionnaire, '2026-12-30', 'Foy’s');

        $this->refus(fn () => $this->boutique->annuler($commande, $this->acheteur), 'pas prise en charge');
        $this->refus(fn () => $this->boutique->annuler($commande, $this->gestionnaire), 'motif');

        $commande = $this->boutique->annuler($commande, $this->gestionnaire, 'Rupture chez le fournisseur');
        $this->assertSame('Rupture chez le fournisseur', $commande->motif_annulation);
        $this->assertSame(10000, $this->solde());
    }

    public function test_un_autre_acheteur_ne_peut_pas_annuler_la_commande(): void
    {
        $commande = $this->commander([['article_id' => $this->polo->id, 'qte' => 1]]);
        $autre = Pg::factory()->create();
        $this->donnerRole($autre, [Permission::AcheterALaBoutique]);

        $this->refus(fn () => $this->boutique->annuler($commande, $autre), 'Tu ne peux annuler');
    }

    public function test_un_prix_ou_un_stock_negatif_est_refuse(): void
    {
        $this->refus(fn () => $this->boutique->enregistrerArticle($this->cvis, $this->gestionnaire, ['nom' => 'X', 'prix_centimes' => -1, 'stock' => 1]), 'prix');
        $this->refus(fn () => $this->boutique->enregistrerArticle($this->cvis, $this->gestionnaire, ['nom' => 'X', 'prix_centimes' => 1, 'stock' => -1]), 'stock');
        $this->refus(fn () => $this->boutique->enregistrerArticle($this->cvis, $this->gestionnaire, ['nom' => ' ', 'prix_centimes' => 1, 'stock' => 1]), 'nom');
    }

    // --- Écrans ---------------------------------------------------------------------

    private function enModeService(Pg $pg): void
    {
        $this->actingAs($pg)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $pg->id)->value('id')]);
    }

    public function test_l_ecran_d_achat_montre_les_tuiles_et_passe_la_commande(): void
    {
        $this->boutique->fixerLeStock($this->cvis, $this->gestionnaire, $this->casquette, 0);

        $this->actingAs($this->acheteur);
        Livewire::test(Acheter::class)
            ->assertSee('Polo')
            ->assertDontSee('Casquette')
            ->call('ajouter', $this->polo->id)
            ->call('ajouter', $this->polo->id)
            ->assertSeeHtml('data-test="panier"')
            ->assertSee('50,00 €')
            ->call('commander')
            ->assertSee('Commande passée et payée')
            ->assertSeeHtml('data-test="commande"');

        $this->assertSame(5000, $this->solde());
        $this->assertSame(3, $this->polo->fresh()->stock);
    }

    public function test_l_ecran_d_achat_refuse_sans_permission(): void
    {
        $this->actingAs(Pg::factory()->create())->get(route('boutique'))->assertForbidden();
        $this->actingAs($this->acheteur)->get(route('boutique'))->assertOk()->assertSee('Polo');
    }

    public function test_l_acheteur_annule_sa_commande_depuis_l_ecran(): void
    {
        $commande = $this->commander([['article_id' => $this->polo->id, 'qte' => 1]]);
        $this->actingAs($this->acheteur);

        Livewire::test(Acheter::class)->call('annuler', $commande->id)->assertSee('remboursé');
        $this->assertSame(StatutBoutique::Annulee, $commande->fresh()->statut);
    }

    public function test_le_cvis_traite_les_commandes_depuis_son_ecran(): void
    {
        $commande = $this->commander([['article_id' => $this->polo->id, 'qte' => 1]]);
        $this->enModeService($this->gestionnaire);

        Livewire::test(Commandes::class)
            ->assertSeeHtml('data-test="commande"')
            ->set("livraison.{$commande->id}.date", '2026-12-30')
            ->set("livraison.{$commande->id}.lieu", 'Foy’s')
            ->call('planifier', $commande->id)
            ->assertSee('Livraison enregistrée')
            ->call('livrer', $commande->id)
            ->assertSee('livrée');

        $this->assertSame(StatutBoutique::Livree, $commande->fresh()->statut);
    }

    public function test_l_ecran_du_cvis_est_ferme_aux_autres(): void
    {
        $this->actingAs($this->acheteur);
        $this->get(route('service.boutique'))->assertForbidden();
    }

    public function test_le_catalogue_se_gere_depuis_l_ecran(): void
    {
        $this->enModeService($this->gestionnaire);

        Livewire::test(Catalogue::class)
            ->set('nom', 'Gourde')
            ->set('prix', '12,50')
            ->set('stock', 4)
            ->call('ajouter')
            ->assertSee('Article ajouté')
            ->set("edition.{$this->polo->id}.stock", 0)
            ->call('enregistrer', $this->polo->id)
            ->assertSee('Stock à 0 : invisible');

        $gourde = BoutiqueArticle::where('nom', 'Gourde')->firstOrFail();
        $this->assertSame(1250, $gourde->prix_centimes);
        $this->assertSame(0, $this->polo->fresh()->stock);
    }

    public function test_le_prix_doit_etre_un_montant(): void
    {
        $this->enModeService($this->gestionnaire);

        Livewire::test(Catalogue::class)->set('nom', 'Gourde')->set('prix', 'abc')->call('ajouter')->assertSee('prix en euros');
        $this->assertSame(0, BoutiqueArticle::where('nom', 'Gourde')->count());
    }

    public function test_le_menu_pg_a_le_cvis_sous_le_micromarche_et_plus_envoyer(): void
    {
        $this->actingAs($this->acheteur);
        $html = $this->get(route('accueil'))->assertOk()->getContent();

        $this->assertStringContainsString('data-test="menu-boutique"', $html);
        $this->assertStringNotContainsString('data-test="menu-envoyer"', $html);

        $sans = Pg::factory()->create();
        $this->assertStringNotContainsString('data-test="menu-boutique"', $this->actingAs($sans)->get(route('accueil'))->getContent());
    }

    public function test_envoyer_a_un_pg_s_atteint_depuis_recharger(): void
    {
        $this->journal->ouvrirCompte(Entite::Asso, $this->acheteur->id);
        $this->actingAs($this->acheteur)->get(route('recharger'))->assertOk()->assertSeeHtml('data-test="lien-envoyer"');
    }

    public function test_les_commandes_sont_dans_l_export_rgpd(): void
    {
        $this->commander([['article_id' => $this->polo->id, 'qte' => 1]]);
        $export = app(ExportDonnees::class)->pour($this->acheteur);

        $this->assertSame('Polo', $export['commandes_eboutique'][0]['articles'][0]['article']);
    }

    public function test_l_admin_iresam_achete_et_gere_sans_role_du_cvis(): void
    {
        $admin = $this->adminIresam();
        $this->journal->ouvrirCompte(Entite::Asso, $admin->id);
        $this->journal->enregistrer(new NouvelleEcriture(Entite::Asso, $admin->id, TypeMouvement::RechargeCb, 5000, Canal::Prestataire));

        $this->actingAs($admin);
        $this->get(route('boutique'))->assertOk()->assertSee('Polo');
        $this->assertStringContainsString('data-test="menu-boutique"', $this->get(route('accueil'))->getContent());

        $this->get(route('service.boutique'))->assertOk();
        $this->get(route('service.boutique.catalogue'))->assertOk()->assertSee('Polo');

        $commande = $this->commander([['article_id' => $this->polo->id, 'qte' => 1]], $admin);
        Livewire::test(Commandes::class)
            ->set("livraison.{$commande->id}.date", '2026-12-30')
            ->set("livraison.{$commande->id}.lieu", 'Foy’s')
            ->call('planifier', $commande->id)
            ->assertSee('Livraison enregistrée');
    }

    public function test_l_admin_voit_l_entree_du_cvis_en_mode_service(): void
    {
        $admin = $this->adminIresam();
        $this->enModeService($admin);

        $this->get(route('service.tableau'))->assertOk()->assertSeeHtml('data-test="ouvrir-boutique"');
        $this->assertStringContainsString('data-test="menu-gestion-boutique"', $this->get(route('service.tableau'))->getContent());
    }

    public function test_la_migration_active_le_cvis_sous_toutes_ses_ecritures(): void
    {
        $this->cvis->update(['boutique' => false, 'nom' => 'C VIS']);
        Pians::factory()->create(['nom' => 'bb']);

        (require base_path('database/migrations/2026_12_23_200001_activer_la_boutique_du_cvis.php'))->up();
        $this->assertTrue($this->cvis->fresh()->boutique);
        $this->assertSame(1, Pians::where('boutique', true)->count());
    }

    public function test_la_migration_ne_change_rien_si_un_pians_tient_deja_la_boutique(): void
    {
        $autre = Pians::factory()->create(['nom' => 'C-vis bis', 'boutique' => false]);
        (require base_path('database/migrations/2026_12_23_200001_activer_la_boutique_du_cvis.php'))->up();
        $this->assertFalse($autre->fresh()->boutique);
    }

    public function test_un_role_du_cvis_sans_la_permission_ou_sans_le_reglage_est_refuse(): void
    {
        $sansDroit = Pg::factory()->create();
        $this->donnerRole($sansDroit, [Permission::Buquer], $this->cvis);
        $this->enModeService($sansDroit);
        $this->get(route('service.boutique'))->assertForbidden();

        $this->cvis->update(['boutique' => false]);
        $this->enModeService($this->gestionnaire);
        $this->get(route('service.boutique'))->assertForbidden();
    }

    public function test_un_role_sans_pians_qui_a_la_permission_gere_la_boutique_du_cvis(): void
    {
        $membre = Pg::factory()->create();
        $this->donnerRole($membre, [Permission::GererBoutique]);
        $this->enModeService($membre);

        $this->get(route('service.tableau'))->assertOk()->assertSeeHtml('data-test="ouvrir-boutique"');
        $this->assertStringContainsString('data-test="menu-gestion-boutique"', $this->get(route('service.tableau'))->getContent());
        $this->get(route('service.boutique'))->assertOk();
        $this->get(route('service.boutique.catalogue'))->assertOk()->assertSee('Polo');
    }

    public function test_le_menu_et_les_pages_suivent_la_meme_regle(): void
    {
        // Rôle d'un autre pian's avec la permission : ni entrée de menu, ni accès.
        $autre = Pians::factory()->create(['nom' => 'bb']);
        $membre = Pg::factory()->create();
        $this->donnerRole($membre, [Permission::GererBoutique], $autre);
        $this->enModeService($membre);

        $this->assertStringNotContainsString('data-test="menu-gestion-boutique"', $this->get(route('service.tableau'))->getContent());
        $this->get(route('service.boutique'))->assertForbidden();
    }

    public function test_un_compte_zk_voit_la_boutique_avec_un_message_et_ne_peut_pas_commander(): void
    {
        $this->acheteur->update(['zk_asso' => true, 'motif_zk_asso' => 'Négatif à l’heure de blocage']);

        $this->actingAs($this->acheteur)->get(route('boutique'))->assertOk()->assertSee('Polo')->assertSeeHtml('data-test="inaccessible"');
        $this->assertStringContainsString('data-test="menu-boutique"', $this->get(route('accueil'))->getContent());

        $this->refus(fn () => $this->commander([['article_id' => $this->polo->id, 'qte' => 1]]), 'ZK');
        $this->assertSame(5, $this->polo->fresh()->stock);
        $this->assertSame(10000, $this->solde());
    }

    public function test_le_cvis_zk_gere_quand_meme_la_boutique(): void
    {
        $this->gestionnaire->update(['zk_asso' => true, 'motif_zk_asso' => 'Négatif']);
        $this->enModeService($this->gestionnaire);

        $this->get(route('service.boutique'))->assertOk();
    }

    public function test_boutique_ouverte_a_tous_sans_permission(): void
    {
        $pg = Pg::factory()->create();
        $this->assertFalse($this->boutique->droitDAcheter($pg));

        Reglages::definir('boutique.ouverte_a_tous', 1, $this->gestionnaire->id);

        $this->assertTrue($this->boutique->droitDAcheter($pg));
    }

    public function test_changer_un_prix_ne_remet_pas_en_stock_ce_qui_s_est_vendu(): void
    {
        $this->enModeService($this->gestionnaire);
        $catalogue = Livewire::test(Catalogue::class);

        $this->commander([['article_id' => $this->polo->id, 'qte' => 3]]);
        $catalogue->set("edition.{$this->polo->id}.prix", '30')->call('enregistrer', $this->polo->id)
            ->assertSet("edition.{$this->polo->id}.stock", 2);
        $this->assertSame([3000, 2], [$this->polo->refresh()->prix_centimes, $this->polo->stock]);

        // Un stock tapé reste la valeur exacte à avoir.
        $catalogue->set("edition.{$this->polo->id}.stock", 12)->call('enregistrer', $this->polo->id);
        $this->assertSame(12, $this->polo->refresh()->stock);
    }

    public function test_une_image_refusee_n_ajoute_pas_l_article_en_double(): void
    {
        $this->enModeService($this->gestionnaire);
        $catalogue = Livewire::test(Catalogue::class)->set('nom', 'Bonnet')->set('prix', '8')->set('stock', 4)
            ->set('nouvelleImage', UploadedFile::fake()->create('bonnet.heic', 20, 'image/heic'))->call('ajouter');
        $this->assertSame(0, BoutiqueArticle::where('nom', 'Bonnet')->count());

        $catalogue->set('nouvelleImage', null)->call('ajouter');
        $this->assertSame(1, BoutiqueArticle::where('nom', 'Bonnet')->count());
    }

    public function test_un_stock_vide_ou_absurde_ne_casse_pas_la_page(): void
    {
        $this->enModeService($this->gestionnaire);
        // Le champ vidé part dans la même requête que « Ajouter », comme dans le navigateur.
        Livewire::test(Catalogue::class)
            ->update([['method' => 'ajouter', 'params' => [], 'path' => '']], ['nom' => 'Bonnet', 'prix' => '8', 'stock' => ''])
            ->assertSee('Article ajouté');
        $this->refus(fn () => $this->boutique->enregistrerArticle($this->cvis, $this->gestionnaire, ['nom' => 'X', 'prix_centimes' => 100, 'stock' => 3017620422003]), 'stock');
    }

    public function test_un_prix_change_pendant_le_panier_ne_debite_pas_sans_le_dire(): void
    {
        $ecran = Livewire::actingAs($this->acheteur)->test(Acheter::class)->call('ajouter', $this->polo->id);
        $this->polo->update(['prix_centimes' => 4000]);

        $ecran->call('commander')->assertSee('prix a changé');
        $this->assertSame(10000, $this->solde());
        $this->assertSame(5, $this->polo->refresh()->stock);

        $ecran->call('commander');
        $this->assertSame(6000, $this->solde());
    }

    public function test_le_panier_montre_le_solde_apres_l_achat(): void
    {
        Livewire::actingAs($this->acheteur)->test(Acheter::class)
            ->assertDontSee('Solde après l’achat')
            ->call('ajouter', $this->polo->id)
            ->assertSee('Solde après l’achat')->assertSee(Montant::formater(7500));
    }
}
