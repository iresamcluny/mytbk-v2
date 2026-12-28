<?php

namespace Tests\Feature\Commandes;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Caisse\GestionConsos;
use App\Domaines\Caisse\PinBloque;
use App\Domaines\Caisse\PinServeur;
use App\Domaines\Caisse\Produit;
use App\Domaines\Commandes\Commande;
use App\Domaines\Commandes\CommandeRefusee;
use App\Domaines\Commandes\Commandes;
use App\Domaines\Commandes\OptionCommande;
use App\Domaines\Commandes\ServiceCommandes;
use App\Domaines\Commandes\StatutCommande;
use App\Domaines\Droits\Permission;
use App\Domaines\Historique\Historique;
use App\Domaines\Pians\Pians;
use App\Domaines\Reglages\Reglages;
use App\Domaines\Sondages\Sondage;
use App\Domaines\Sondages\Sondages;
use App\Domaines\Stock\Stock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Le module Commandes (§ 5) : prise de commande payée par un buquage,
 * numéros de ticket, avancement en cuisine, annulation avec remboursement,
 * ruptures, récap de production.
 */
class CommandesTest extends TestCase
{
    use RefreshDatabase;

    private Journal $journal;

    private Commandes $commandes;

    private Pians $burgers;

    private ServiceCommandes $service;

    private Produit $classique;

    private Produit $vege;

    private OptionCommande $sansOignon;

    private OptionCommande $bacon;

    private Pg $comptoir;

    private Pg $cuisinier;

    private Pg $responsable;

    private Pg $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->journal = app(Journal::class);
        $this->commandes = app(Commandes::class);

        $this->burgers = Pians::factory()->create(['nom' => 'burgers', 'a_une_caisse' => false]);
        $this->service = ServiceCommandes::factory()->create(['pians_id' => $this->burgers->id, 'prefixe' => 'B']);
        $this->classique = Produit::factory()->create(['pians_id' => $this->burgers->id, 'nom' => 'Burger classique', 'prix_centimes' => 600]);
        $this->vege = Produit::factory()->create(['pians_id' => $this->burgers->id, 'nom' => 'Burger végé', 'prix_centimes' => 650]);
        $this->sansOignon = OptionCommande::factory()->create(['pians_id' => $this->burgers->id, 'nom' => 'Sans oignon', 'groupe' => 'Retraits']);
        $this->bacon = OptionCommande::factory()->create(['pians_id' => $this->burgers->id, 'nom' => 'Bacon', 'groupe' => 'Suppléments', 'supplement_centimes' => 50]);

        $this->comptoir = Pg::factory()->create();
        $this->donnerRole($this->comptoir, [Permission::PrendreCommande], $this->burgers);
        $this->cuisinier = Pg::factory()->create();
        $this->donnerRole($this->cuisinier, [Permission::Cuisine], $this->burgers);
        $this->responsable = Pg::factory()->create();
        $this->donnerRole($this->responsable, [Permission::PrendreCommande, Permission::Cuisine, Permission::AnnulerHorsDelai, Permission::GererProduits], $this->burgers);

        $this->client = Pg::factory()->create(['buque' => 'Machin']);
        $this->journal->ouvrirCompte(Entite::Asso, $this->client->id);
        $this->crediter($this->client, 3000);
    }

    private function crediter(Pg $pg, int $centimes, Entite $entite = Entite::Asso): void
    {
        $this->journal->enregistrer(new NouvelleEcriture(
            $entite, $pg->id, $entite === Entite::Asso ? TypeMouvement::RechargeCb : TypeMouvement::ApproEspeces, $centimes, Canal::Prestataire,
        ));
    }

    /** @param  list<array{produit_id: int, qte: int, options?: list<int>}>|null  $lignes */
    private function commander(?array $lignes = null, ?Pg $client = null, ?string $uuid = null): Commande
    {
        return $this->commandes->prendre(
            $this->burgers,
            $client ?? $this->client,
            $lignes ?? [['produit_id' => $this->classique->id, 'qte' => 1]],
            $this->comptoir,
            $uuid ?? (string) Str::uuid(),
        );
    }

    private function solde(?Pg $pg = null): int
    {
        return $this->journal->solde(Entite::Asso, ($pg ?? $this->client)->id);
    }

    // --- Prendre une commande ---------------------------------------------------------------

    public function test_une_commande_debite_le_total_avec_les_options_et_garde_le_detail(): void
    {
        $commande = $this->commander([
            ['produit_id' => $this->classique->id, 'qte' => 2, 'options' => [$this->sansOignon->id, $this->bacon->id]],
            ['produit_id' => $this->vege->id, 'qte' => 1],
        ]);

        // 2 × (6,00 + 0,50) + 6,50 = 19,50 €
        $this->assertSame(1950, $commande->montant_centimes);
        $this->assertSame(3000 - 1950, $this->solde());
        $this->assertSame('B-001', $commande->ticket);
        $this->assertSame(StatutCommande::AFaire, $commande->statut);
        $this->assertSame($this->comptoir->id, $commande->pris_par_pg_id);

        $buquage = $commande->buquage();
        $this->assertSame(-1950, $buquage->montant_centimes);
        $this->assertSame($this->burgers->id, $buquage->pians_id);
        $this->assertSame($this->comptoir->id, $buquage->operateur_pg_id);
        $lignes = $buquage->lignes()->orderBy('id')->get();
        $this->assertSame(['Burger classique (Sans oignon, Bacon)', 'Burger végé'], $lignes->pluck('libelle')->all());
        $this->assertSame([650, 650], $lignes->pluck('prix_unitaire_centimes')->all());

        $ligne = $commande->lignes->first();
        $this->assertSame('Sans oignon, Bacon', $ligne->optionsEnTexte());
        $this->assertSame(600, $ligne->prix_unitaire_centimes);
        $this->assertSame(1300, $ligne->totalCentimes());
    }

    public function test_les_tickets_se_numerotent_et_repartent_a_zero_avec_la_journee_de_service(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-12 20:00:00', 'Europe/Paris'));
        $this->assertSame('B-001', $this->commander()->ticket);
        $this->assertSame('B-002', $this->commander()->ticket);

        // 1 h du matin : toujours la même journée de service (nouvelle journée à 5 h).
        Carbon::setTestNow(Carbon::parse('2026-12-13 01:00:00', 'Europe/Paris'));
        $this->assertSame('B-003', $this->commander()->ticket);

        Carbon::setTestNow(Carbon::parse('2026-12-13 06:00:00', 'Europe/Paris'));
        $this->assertSame('B-001', $this->commander()->ticket);

        Reglages::definir('commandes.heure_nouveau_jour', 0, $this->adminIresam()->id);
        Carbon::setTestNow(Carbon::parse('2026-12-14 00:30:00', 'Europe/Paris'));
        $this->assertSame('B-001', $this->commander()->ticket);
        Carbon::setTestNow();
    }

    public function test_un_double_envoi_ne_debite_et_ne_cree_qu_une_commande(): void
    {
        $uuid = (string) Str::uuid();
        $premiere = $this->commander(null, null, $uuid);
        $seconde = $this->commander(null, null, $uuid);

        $this->assertSame($premiere->id, $seconde->id);
        $this->assertSame(1, Commande::count());
        $this->assertSame(2400, $this->solde());
    }

    public function test_un_meme_uuid_ne_sert_pas_pour_un_autre_client(): void
    {
        $uuid = (string) Str::uuid();
        $this->commander(null, null, $uuid);
        $autre = Pg::factory()->create();
        $this->journal->ouvrirCompte(Entite::Asso, $autre->id);

        $this->expectException(CommandeRefusee::class);
        $this->commander(null, $autre, $uuid);
    }

    public function test_il_faut_la_permission_de_prendre_commande_sur_ce_service(): void
    {
        $ailleurs = Pians::factory()->create(['a_une_caisse' => false]);
        $autreServeur = Pg::factory()->create();
        $this->donnerRole($autreServeur, [Permission::PrendreCommande], $ailleurs);

        foreach ([$this->cuisinier, $autreServeur] as $pg) {
            try {
                $this->commandes->prendre($this->burgers, $this->client, [['produit_id' => $this->classique->id, 'qte' => 1]], $pg, (string) Str::uuid());
                $this->fail('Une commande ne se prend pas sans la permission.');
            } catch (CommandeRefusee $e) {
                $this->assertStringContainsString('Tu ne peux pas prendre', $e->getMessage());
            }
        }
        $this->assertSame(3000, $this->solde());
    }

    public function test_un_pian_s_sans_service_de_commandes_est_refuse(): void
    {
        $bar = Pians::factory()->create();
        $this->expectException(CommandeRefusee::class);
        $this->commandes->prendre($bar, $this->client, [['produit_id' => 1, 'qte' => 1]], $this->comptoir, (string) Str::uuid());
    }

    public function test_un_service_ferme_ne_prend_plus_de_commande_mais_les_tickets_en_cours_continuent(): void
    {
        $enCours = $this->commander();
        $this->commandes->ouvrirLeService($this->burgers, false, $this->cuisinier);

        try {
            $this->commander();
            $this->fail('Le service fermé refuse.');
        } catch (CommandeRefusee $e) {
            $this->assertStringContainsString('ne prend plus de commandes', $e->getMessage());
        }

        $this->assertSame(StatutCommande::EnPreparation, $this->commandes->avancer($enCours, $this->cuisinier)->statut);

        $this->commandes->ouvrirLeService($this->burgers, true, $this->cuisinier);
        $this->assertSame('B-002', $this->commander()->ticket);
    }

    public function test_un_compte_zk_ou_desactive_est_refuse(): void
    {
        foreach ([['zk_asso' => true], ['etat' => EtatCompte::Desactive]] as $attributs) {
            $this->client->forceFill($attributs)->save();
            try {
                $this->commander();
                $this->fail('Un compte non actif ne commande pas.');
            } catch (CommandeRefusee $e) {
                $this->assertStringContainsString('voir le trésorier', $e->getMessage());
            }
        }
        $this->assertSame(0, Commande::count());
    }

    public function test_un_sondage_obligatoire_clos_bloque_la_commande_jusqu_au_vote(): void
    {
        $this->client->forceFill(['created_at' => now()->subMonths(3)])->save();
        $sondage = Sondage::factory()->clos()->obligatoire()->create();

        try {
            $this->commander();
            $this->fail('Le client n’a pas voté : il ne peut pas commander.');
        } catch (CommandeRefusee $e) {
            $this->assertStringContainsString($sondage->titre, $e->getMessage());
        }
        $this->assertSame(0, Commande::count());

        app(Sondages::class)->voter($sondage, $this->client, [$sondage->choix()->first()->id]);
        $this->assertSame(1, $this->commander()->lignes->count());
    }

    public function test_un_client_sans_compte_de_l_entite_du_service_est_refuse(): void
    {
        $sansCompte = Pg::factory()->create();
        $this->expectException(CommandeRefusee::class);
        $this->expectExceptionMessage('n’a pas de compte');
        $this->commander(null, $sansCompte);
    }

    public function test_un_solde_insuffisant_ne_laisse_ni_commande_ni_debit(): void
    {
        $pauvre = Pg::factory()->create();
        $this->journal->ouvrirCompte(Entite::Asso, $pauvre->id);

        Reglages::definir('argent.decouvert_asso_centimes', 0, $this->adminIresam()->id);

        try {
            $this->commander([['produit_id' => $this->classique->id, 'qte' => 1, 'options' => [$this->bacon->id]]], $pauvre);
            $this->fail('Le journal doit refuser.');
        } catch (CommandeRefusee $e) {
            $this->assertStringContainsString('Solde insuffisant', $e->getMessage());
        }

        $this->assertSame(0, Commande::count());
        $this->assertSame(0, $this->solde($pauvre));
    }

    public function test_le_mode_absence_du_client_bloque_la_commande(): void
    {
        $this->journal->changerModeAbsence(Entite::Asso, $this->client->id, true);

        $this->expectException(CommandeRefusee::class);
        $this->expectExceptionMessage('mode absence');
        $this->commander();
    }

    public function test_une_commande_vide_trop_grosse_ou_trop_chere_est_refusee(): void
    {
        foreach ([
            [[], 'vide'],
            [[['produit_id' => $this->classique->id, 'qte' => 0]], 'vide'],
            [[['produit_id' => $this->classique->id, 'qte' => 21]], 'Trop de consos'],
        ] as [$lignes, $attendu]) {
            try {
                $this->commander($lignes);
                $this->fail('Refusée attendue.');
            } catch (CommandeRefusee $e) {
                $this->assertStringContainsString($attendu, $e->getMessage());
            }
        }

        Reglages::definir('caisse.montant_max_centimes', 1000, $this->adminIresam()->id);
        $this->expectException(CommandeRefusee::class);
        $this->expectExceptionMessage('Montant trop élevé');
        $this->commander([['produit_id' => $this->classique->id, 'qte' => 2]]);
    }

    public function test_le_nombre_maximum_de_consos_est_un_reglage(): void
    {
        Reglages::definir('commandes.articles_max', 2, $this->adminIresam()->id);

        $this->expectException(CommandeRefusee::class);
        $this->expectExceptionMessage('maximum 2');
        $this->commander([['produit_id' => $this->classique->id, 'qte' => 3]]);
    }

    public function test_les_lignes_identiques_sont_regroupees(): void
    {
        $commande = $this->commander([
            ['produit_id' => $this->classique->id, 'qte' => 1, 'options' => [$this->bacon->id, $this->sansOignon->id]],
            ['produit_id' => $this->classique->id, 'qte' => 2, 'options' => [$this->sansOignon->id, $this->bacon->id, $this->bacon->id]],
            ['produit_id' => $this->classique->id, 'qte' => 1],
        ]);

        $this->assertSame([3, 1], $commande->lignes->pluck('quantite')->all());
        $this->assertSame(2, $commande->lignes->count());
    }

    public function test_une_conso_d_un_autre_service_ou_masquee_est_refusee(): void
    {
        $autre = Produit::factory()->create(['nom' => 'Kro']);
        $this->vege->update(['actif' => false]);

        foreach ([$autre, $this->vege] as $produit) {
            try {
                $this->commander([['produit_id' => $produit->id, 'qte' => 1]]);
                $this->fail('Refusée attendue.');
            } catch (CommandeRefusee $e) {
                $this->assertStringContainsString('plus disponible', $e->getMessage());
            }
        }
    }

    public function test_une_option_inconnue_masquee_en_rupture_ou_d_un_autre_service_est_refusee(): void
    {
        $etrangere = OptionCommande::factory()->create();
        $masquee = OptionCommande::factory()->create(['pians_id' => $this->burgers->id, 'actif' => false]);
        $this->bacon->update(['en_rupture' => true]);

        foreach ([$etrangere, $masquee, $this->bacon] as $option) {
            try {
                $this->commander([['produit_id' => $this->classique->id, 'qte' => 1, 'options' => [$option->id]]]);
                $this->fail('Refusée attendue.');
            } catch (CommandeRefusee $e) {
                $this->assertStringContainsString('option', $e->getMessage());
            }
        }
        $this->assertSame(0, Commande::count());
    }

    public function test_pas_d_alcool_pour_un_compte_sans_alcool_avec_un_message_discret(): void
    {
        $biere = Produit::factory()->alcoolisee()->create(['pians_id' => $this->burgers->id, 'nom' => 'Bière', 'prix_centimes' => 250]);
        $this->client->forceFill(['avec_alcool' => false])->save();

        $this->expectException(CommandeRefusee::class);
        $this->expectExceptionMessage('Produit refusé pour ce compte');
        $this->commander([['produit_id' => $biere->id, 'qte' => 1]]);
    }

    public function test_un_service_du_compte_mp_debite_le_compte_mp(): void
    {
        $mp = Pians::factory()->mp()->create(['a_une_caisse' => false]);
        ServiceCommandes::factory()->create(['pians_id' => $mp->id, 'prefixe' => 'C']);
        $crepe = Produit::factory()->create(['pians_id' => $mp->id, 'nom' => 'Crêpe', 'prix_centimes' => 200]);
        $serveur = Pg::factory()->create();
        $this->donnerRole($serveur, [Permission::PrendreCommande], $mp);
        $this->journal->ouvrirCompte(Entite::Mp, $this->client->id);
        $this->crediter($this->client, 1000, Entite::Mp);

        $commande = $this->commandes->prendre($mp, $this->client, [['produit_id' => $crepe->id, 'qte' => 2]], $serveur, (string) Str::uuid());

        $this->assertSame('C-001', $commande->ticket);
        $this->assertSame(Entite::Mp, $commande->entite);
        $this->assertSame(600, $this->journal->solde(Entite::Mp, $this->client->id));
        $this->assertSame(3000, $this->solde());
    }

    public function test_la_commande_decompte_le_stock_et_l_annulation_le_remet(): void
    {
        $stock = app(Stock::class);
        $article = $stock->enregistrerArticle($this->burgers, $this->responsable, ['nom' => 'Pain à burger', 'unite' => 'pain', 'seuil_alerte' => 0]);
        $conditionnement = $stock->ajouterConditionnement($article, 'Sachet de 10', 10, null);
        $stock->recevoir($this->burgers, $this->responsable, [['conditionnement_id' => $conditionnement->id, 'nombre' => 1]]);
        app(GestionConsos::class)->definirComposition($this->classique, [$article->id => 1], $this->responsable);

        $commande = $this->commander([['produit_id' => $this->classique->id, 'qte' => 3]]);
        $this->assertSame(7, $stock->quantite($article));

        $this->commandes->annuler($commande, $this->comptoir);
        $this->assertSame(10, $stock->quantite($article));
    }

    // --- Faire avancer ----------------------------------------------------------------------------

    public function test_la_commande_avance_d_etape_en_etape_avec_les_heures(): void
    {
        $commande = $this->commander();

        $commande = $this->commandes->avancer($commande, $this->cuisinier);
        $this->assertSame(StatutCommande::EnPreparation, $commande->statut);
        $this->assertNotNull($commande->en_preparation_le);

        $commande = $this->commandes->avancer($commande, $this->cuisinier);
        $this->assertSame(StatutCommande::Prete, $commande->statut);
        $this->assertNotNull($commande->prete_le);

        // Le comptoir remet le burger.
        $commande = $this->commandes->avancer($commande, $this->comptoir);
        $this->assertSame(StatutCommande::Retiree, $commande->statut);
        $this->assertNotNull($commande->retiree_le);

        $this->expectException(CommandeRefusee::class);
        $this->commandes->avancer($commande, $this->cuisinier);
    }

    public function test_on_peut_revenir_en_arriere_d_une_etape(): void
    {
        $commande = $this->commander();
        $this->commandes->avancer($commande, $this->cuisinier);
        $commande = $this->commandes->avancer($commande->fresh(), $this->cuisinier);
        $this->assertNotNull($commande->prete_le);

        $commande = $this->commandes->reculer($commande, $this->cuisinier);
        $this->assertSame(StatutCommande::EnPreparation, $commande->statut);
        $this->assertNull($commande->prete_le);
        $this->assertNotNull($commande->en_preparation_le);

        $commande = $this->commandes->reculer($commande, $this->cuisinier);
        $this->assertSame(StatutCommande::AFaire, $commande->statut);
        $this->assertNull($commande->en_preparation_le);

        $this->expectException(CommandeRefusee::class);
        $this->commandes->reculer($commande, $this->cuisinier);
    }

    public function test_un_double_appui_n_avance_qu_une_fois(): void
    {
        $commande = $this->commander();

        $this->commandes->avancer($commande, $this->cuisinier, StatutCommande::AFaire);
        // Un second écran montrait encore « à faire » : il ne fait pas avancer de nouveau.
        $apres = $this->commandes->avancer($commande, $this->cuisinier, StatutCommande::AFaire);

        $this->assertSame(StatutCommande::EnPreparation, $apres->statut);
        $this->assertSame(StatutCommande::EnPreparation, $commande->fresh()->statut);
    }

    public function test_il_faut_etre_cuisine_ou_comptoir_de_ce_service_pour_avancer(): void
    {
        $commande = $this->commander();
        $intrus = Pg::factory()->create();
        $this->donnerRole($intrus, [Permission::Cuisine, Permission::PrendreCommande], Pians::factory()->create());

        $this->expectException(CommandeRefusee::class);
        $this->commandes->avancer($commande, $intrus);
    }

    // --- Annuler -----------------------------------------------------------------------------------

    public function test_annuler_avant_la_preparation_rembourse_sans_motif(): void
    {
        $commande = $this->commander();
        $this->assertSame(2400, $this->solde());

        $annulee = $this->commandes->annuler($commande, $this->comptoir);

        $this->assertSame(StatutCommande::Annulee, $annulee->statut);
        $this->assertSame(3000, $this->solde());
        $this->assertNotNull($annulee->remboursement_id);
        $remboursement = Mouvement::de(Entite::Asso)->find($annulee->remboursement_id);
        $this->assertSame(TypeMouvement::Annulation, $remboursement->type);
        $this->assertSame($annulee->mouvement_id, $remboursement->annule_mouvement_id);
        $this->assertSame([], $this->journal->ecarts(Entite::Asso));
        $this->assertTrue(Historique::where('action', 'commande.annulee')->exists());
    }

    public function test_une_commande_ne_s_annule_qu_une_fois(): void
    {
        $commande = $this->commander();
        $this->commandes->annuler($commande, $this->comptoir);

        try {
            $this->commandes->annuler($commande, $this->comptoir);
            $this->fail('Déjà annulée.');
        } catch (CommandeRefusee $e) {
            $this->assertStringContainsString('déjà annulée', $e->getMessage());
        }
        $this->assertSame(3000, $this->solde());
    }

    public function test_seuls_le_comptoir_la_cuisine_ou_un_responsable_annulent_une_commande_a_faire(): void
    {
        $commande = $this->commander();
        $intrus = Pg::factory()->create();
        $this->donnerRole($intrus, [Permission::Buquer], $this->burgers);

        $this->expectException(CommandeRefusee::class);
        $this->commandes->annuler($commande, $intrus);
    }

    public function test_apres_le_debut_de_la_preparation_il_faut_un_responsable_et_un_motif(): void
    {
        $commande = $this->commander();
        $commande = $this->commandes->avancer($commande, $this->cuisinier);

        // Le comptoir seul ne peut pas.
        try {
            $this->commandes->annuler($commande, $this->comptoir, null, 'Il a changé d’avis');
            $this->fail('Il faut un responsable.');
        } catch (CommandeRefusee $e) {
            $this->assertStringContainsString('PIN d’un responsable', $e->getMessage());
        }

        // Un responsable sans motif : refusé.
        try {
            $this->commandes->annuler($commande, $this->comptoir, $this->responsable, ' ');
            $this->fail('Il faut un motif.');
        } catch (CommandeRefusee $e) {
            $this->assertStringContainsString('motif', $e->getMessage());
        }
        $this->assertSame(2400, $this->solde());

        // Le comptoir avec le PIN d'un responsable, ou le responsable lui-même.
        $annulee = $this->commandes->annuler($commande, $this->comptoir, $this->responsable, 'Burger tombé');
        $this->assertSame(StatutCommande::Annulee, $annulee->statut);
        $this->assertSame($this->responsable->id, $annulee->annulee_par_pg_id);
        $this->assertSame('Burger tombé', $annulee->motif_annulation);
        $this->assertSame(3000, $this->solde());

        $autre = $this->commander();
        $autre = $this->commandes->avancer($autre, $this->responsable);
        $this->assertSame(StatutCommande::Annulee, $this->commandes->annuler($autre, $this->responsable, null, 'Rupture de pain')->statut);
    }

    public function test_une_commande_retiree_ne_s_annule_pas_ici(): void
    {
        $commande = $this->commander();
        foreach (range(1, 3) as $_) {
            $commande = $this->commandes->avancer($commande->fresh(), $this->responsable);
        }

        $this->expectException(CommandeRefusee::class);
        $this->expectExceptionMessage('trésorier');
        $this->commandes->annuler($commande, $this->responsable, $this->responsable, 'Erreur');
    }

    public function test_le_pin_d_un_responsable_se_lit_pour_un_service_avec_une_limite_d_essais(): void
    {
        $pin = app(PinServeur::class)->generer($this->responsable);

        $this->assertSame($this->responsable->id, app(PinServeur::class)->identifierPourService($pin, $this->burgers)?->id);
        $this->assertNull(app(PinServeur::class)->identifierPourService('000000', $this->burgers));

        $this->expectException(PinBloque::class);
        for ($i = 0; $i < 5; $i++) {
            app(PinServeur::class)->identifierPourService('999999', $this->burgers);
        }
    }

    // --- Ruptures ----------------------------------------------------------------------------------

    public function test_une_conso_en_rupture_disparait_de_la_prise_de_commande_puis_revient(): void
    {
        $this->commandes->declarerRuptureProduit($this->burgers, $this->vege, true, $this->cuisinier);
        $this->assertSame([$this->vege->id], $this->commandes->produitsEnRupture($this->burgers));

        try {
            $this->commander([['produit_id' => $this->vege->id, 'qte' => 1]]);
            $this->fail('En rupture.');
        } catch (CommandeRefusee $e) {
            $this->assertStringContainsString('plus disponible', $e->getMessage());
        }

        $this->commandes->declarerRuptureProduit($this->burgers, $this->vege, false, $this->cuisinier);
        $this->assertSame([], $this->commandes->produitsEnRupture($this->burgers));
        $this->assertSame('B-001', $this->commander([['produit_id' => $this->vege->id, 'qte' => 1]])->ticket);
    }

    public function test_une_option_en_rupture_n_est_plus_proposee(): void
    {
        $this->assertCount(2, OptionCommande::proposees($this->burgers)->get());

        $this->commandes->declarerRuptureOption($this->burgers, $this->bacon, true, $this->cuisinier);

        $this->assertSame(['Sans oignon'], OptionCommande::proposees($this->burgers)->pluck('nom')->all());
        $this->commandes->declarerRuptureOption($this->burgers, $this->bacon, false, $this->responsable);
        $this->assertCount(2, OptionCommande::proposees($this->burgers)->get());
    }

    public function test_declarer_une_rupture_demande_d_etre_cuisine_ou_de_gerer_la_carte(): void
    {
        $this->expectException(CommandeRefusee::class);
        $this->commandes->declarerRuptureProduit($this->burgers, $this->vege, true, $this->comptoir);
    }

    // --- Activer le module ------------------------------------------------------------------------------

    public function test_seul_un_admin_iresam_active_un_service_de_commandes(): void
    {
        $crepes = Pians::factory()->create(['nom' => 'crêpes', 'a_une_caisse' => false]);

        try {
            $this->commandes->activerService($crepes, $this->responsable, 'C');
            $this->fail('Réservé aux admins.');
        } catch (CommandeRefusee $e) {
            $this->assertStringContainsString('admin iresam', $e->getMessage());
        }

        $service = $this->commandes->activerService($crepes, $this->adminIresam(), 'cr');
        $this->assertSame('CR', $service->prefixe);
        $this->assertTrue($service->ouvert);
        $this->assertTrue(Historique::where('action', 'commandes.service_active')->exists());

        $this->expectException(CommandeRefusee::class);
        $this->commandes->activerService($crepes, $this->adminIresam(), 'trop long');
    }

    // --- Ce que voit la cuisine ----------------------------------------------------------------------------

    public function test_le_recap_de_production_compte_les_burgers_a_lancer_et_leurs_options(): void
    {
        $this->commander([['produit_id' => $this->classique->id, 'qte' => 2, 'options' => [$this->sansOignon->id]], ['produit_id' => $this->vege->id, 'qte' => 3]]);
        $this->commander([['produit_id' => $this->classique->id, 'qte' => 4]]);
        $lancee = $this->commander([['produit_id' => $this->vege->id, 'qte' => 1]]);
        $this->commandes->avancer($lancee, $this->cuisinier);

        $recap = $this->commandes->recap($this->burgers);

        $this->assertSame(9, $recap['total_a_lancer']);
        $this->assertSame(1, $recap['total_en_cours']);
        $this->assertSame(['Burger classique', 'Burger végé'], array_column($recap['a_lancer'], 'libelle'));
        $this->assertSame([6, 3], array_column($recap['a_lancer'], 'quantite'));
        $this->assertSame(['Sans oignon' => 2], $recap['a_lancer'][0]['options']);
        $this->assertSame('Burger végé', $recap['en_cours'][0]['libelle']);
    }

    public function test_la_cuisine_voit_les_commandes_en_cours_et_les_retirees_recentes_pas_les_annulees(): void
    {
        $retiree = $this->commander();
        foreach (range(1, 3) as $_) {
            $retiree = $this->commandes->avancer($retiree->fresh(), $this->cuisinier);
        }
        $ancienne = $this->commander();
        foreach (range(1, 3) as $_) {
            $ancienne = $this->commandes->avancer($ancienne->fresh(), $this->cuisinier);
        }
        $ancienne->update(['retiree_le' => now()->subHours(2)]);
        $annulee = $this->commandes->annuler($this->commander(), $this->comptoir);
        $enCours = $this->commander();

        $vues = $this->commandes->pourLaCuisine($this->burgers)->pluck('id')->all();

        $this->assertContains($retiree->id, $vues);
        $this->assertContains($enCours->id, $vues);
        $this->assertNotContains($ancienne->id, $vues);
        $this->assertNotContains($annulee->id, $vues);
    }

    public function test_l_attente_se_compte_depuis_la_prise_de_commande(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-12 20:00:00', 'Europe/Paris'));
        $commande = $this->commander();
        Carbon::setTestNow(Carbon::parse('2026-12-12 20:09:30', 'Europe/Paris'));
        $this->assertSame(9, $commande->fresh()->attenteMinutes());

        $this->commandes->avancer($commande, $this->cuisinier);
        $this->commandes->avancer($commande->fresh(), $this->cuisinier);
        Carbon::setTestNow(Carbon::parse('2026-12-12 20:40:00', 'Europe/Paris'));
        // Prête à 20 h 09 : l'attente s'arrête quand le client peut retirer.
        $this->assertSame(9, $commande->fresh()->attenteMinutes());
        Carbon::setTestNow();
    }

    public function test_le_client_est_prevenu_quand_sa_commande_est_prete(): void
    {
        $commande = $this->commander();
        $commande = $this->commandes->avancer($commande, $this->cuisinier);
        $this->assertSame(0, $commande->client->notifications()->count());

        $commande = $this->commandes->avancer($commande, $this->cuisinier);
        $avis = $commande->client->notifications()->first();
        $this->assertSame('Commande prête', $avis->data['titre']);
        $this->assertStringContainsString($commande->ticket, $avis->data['texte']);

        // Remise au client : pas de nouvel avis.
        $this->commandes->avancer($commande, $this->comptoir);
        $this->assertSame(1, $commande->client->notifications()->count());
    }
}
