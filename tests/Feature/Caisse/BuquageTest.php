<?php

namespace Tests\Feature\Caisse;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Exceptions\CompteEnAbsence;
use App\Domaines\Argent\Exceptions\SoldeInsuffisant;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Caisse\BuquageRefuse;
use App\Domaines\Caisse\Buqueur;
use App\Domaines\Caisse\Caisse;
use App\Domaines\Caisse\Produit;
use App\Domaines\Caisse\Suggestions;
use App\Domaines\Droits\Permission;
use App\Domaines\Historique\Historique;
use App\Domaines\Pians\Pians;
use App\Domaines\Reglages\Reglages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Buquer en caisse et annuler (§ 3.3, § 5 bis, § 7.1).
 */
class BuquageTest extends TestCase
{
    use RefreshDatabase;

    private Journal $journal;

    private Buqueur $buqueur;

    private Pians $bar;

    private Caisse $caisse;

    private Pg $serveur;

    private Pg $client;

    private Produit $kro;

    private Produit $coca;

    protected function setUp(): void
    {
        parent::setUp();
        $this->journal = app(Journal::class);
        $this->buqueur = app(Buqueur::class);

        $this->bar = Pians::factory()->create(['nom' => 'bb']);
        $this->caisse = $this->bar->caisses()->create(['nom' => 'Caisse bb 1']);
        $this->kro = Produit::factory()->alcoolisee()->create(['pians_id' => $this->bar->id, 'nom' => 'Kro', 'prix_centimes' => 250]);
        $this->coca = Produit::factory()->create(['pians_id' => $this->bar->id, 'nom' => 'Coca', 'prix_centimes' => 150]);

        $this->serveur = Pg::factory()->create();
        $this->donnerRole($this->serveur, [Permission::Buquer], $this->bar);

        $this->client = Pg::factory()->create(['buque' => 'Machin']);
        $this->journal->ouvrirCompte(Entite::Asso, $this->client->id);
        $this->crediter($this->client, 2000);
    }

    private function crediter(Pg $pg, int $centimes, Entite $entite = Entite::Asso): void
    {
        $this->journal->enregistrer(new NouvelleEcriture(
            $entite, $pg->id, $entite === Entite::Asso ? TypeMouvement::RechargeCb : TypeMouvement::ApproEspeces, $centimes, Canal::Prestataire,
        ));
    }

    /** @param list<array{id: int, qte: int}> $panier */
    private function buquer(array $panier, ?Pg $client = null, ?Pg $serveur = null, ?string $uuid = null): Mouvement
    {
        return $this->buqueur->buquer($this->bar, $client ?? $this->client, $panier, $serveur ?? $this->serveur, $this->caisse, $uuid ?? (string) Str::uuid());
    }

    public function test_un_buquage_debite_le_total_et_garde_le_detail(): void
    {
        $m = $this->buquer([['id' => $this->kro->id, 'qte' => 2], ['id' => $this->coca->id, 'qte' => 1]]);

        $this->assertSame(-650, $m->montant_centimes);
        $this->assertSame(1350, $this->journal->solde(Entite::Asso, $this->client->id));
        $this->assertSame($this->serveur->id, $m->operateur_pg_id);
        $this->assertSame($this->caisse->id, $m->caisse_id);
        $this->assertSame($this->bar->id, $m->pians_id);

        $lignes = $m->lignes()->get();
        $this->assertCount(2, $lignes);
        $this->assertSame(['Kro', 2, 250, 50], [$lignes[0]->libelle, $lignes[0]->quantite, $lignes[0]->prix_unitaire_centimes, $lignes[0]->degre_dixiemes]);
    }

    public function test_le_prix_au_moment_de_la_vente_est_garde(): void
    {
        $m = $this->buquer([['id' => $this->kro->id, 'qte' => 1]]);
        $this->kro->update(['prix_centimes' => 300]);

        $this->assertSame(250, $m->lignes()->first()->prix_unitaire_centimes);
    }

    public function test_la_meme_conso_deux_fois_ne_fait_qu_une_ligne(): void
    {
        $m = $this->buquer([['id' => $this->kro->id, 'qte' => 1], ['id' => $this->kro->id, 'qte' => 2]]);

        $this->assertSame(1, $m->lignes()->count());
        $this->assertSame(3, $m->lignes()->first()->quantite);
    }

    public function test_un_double_envoi_n_est_buque_qu_une_fois(): void
    {
        $uuid = (string) Str::uuid();
        $premier = $this->buquer([['id' => $this->kro->id, 'qte' => 1]], uuid: $uuid);
        $second = $this->buquer([['id' => $this->kro->id, 'qte' => 1]], uuid: $uuid);

        $this->assertTrue($premier->is($second));
        $this->assertSame(1750, $this->journal->solde(Entite::Asso, $this->client->id));
        $this->assertSame(1, $premier->lignes()->count());
    }

    /**
     * Réponse perdue après le débit : la caisse garde l'identifiant. Si le
     * serveur vide le panier et passe au client suivant, ce client est débité
     * lui aussi (une fois, même si sa demande part deux fois).
     */
    public function test_l_identifiant_d_une_vente_deja_passee_ne_fait_pas_sauter_le_buquage_du_client_suivant(): void
    {
        $suivant = Pg::factory()->create();
        $this->journal->ouvrirCompte(Entite::Asso, $suivant->id);
        $this->crediter($suivant, 2000);

        $uuid = (string) Str::uuid();
        $this->buquer([['id' => $this->kro->id, 'qte' => 1]], uuid: $uuid);
        $pourLeSuivant = $this->buquer([['id' => $this->coca->id, 'qte' => 2]], $suivant, uuid: $uuid);
        $encore = $this->buquer([['id' => $this->coca->id, 'qte' => 2]], $suivant, uuid: $uuid);

        $this->assertSame($suivant->id, $pourLeSuivant->pg_id);
        $this->assertTrue($pourLeSuivant->is($encore));
        $this->assertSame(1750, $this->journal->solde(Entite::Asso, $this->client->id));
        $this->assertSame(1700, $this->journal->solde(Entite::Asso, $suivant->id));
    }

    public function test_seul_un_serveur_du_bar_peut_buquer(): void
    {
        $autreBar = Pians::factory()->create();
        $serveurAilleurs = Pg::factory()->create();
        $this->donnerRole($serveurAilleurs, [Permission::Buquer], $autreBar);

        $this->expectException(BuquageRefuse::class);
        $this->buquer([['id' => $this->kro->id, 'qte' => 1]], serveur: $serveurAilleurs);
    }

    public function test_un_compte_zk_est_refuse_en_caisse(): void
    {
        $this->client->update(['zk_asso' => true]);

        $this->expectExceptionMessage('Compte ZK');
        $this->buquer([['id' => $this->kro->id, 'qte' => 1]]);
    }

    public function test_un_zk_mp_n_empeche_pas_de_buquer_dans_un_bar_asso(): void
    {
        $this->client->update(['zk_mp' => true, 'motif_zk_mp' => 'Negat’ss']);

        $this->assertNotNull($this->buquer([['id' => $this->kro->id, 'qte' => 1]])->id);
    }

    public function test_un_compte_desactive_est_refuse_en_caisse(): void
    {
        $this->client->update(['etat' => EtatCompte::Desactive]);

        $this->expectExceptionMessage('Compte désactivé');
        $this->buquer([['id' => $this->kro->id, 'qte' => 1]]);
    }

    public function test_pas_d_alcool_pour_un_compte_sans_alcool_avec_un_message_discret(): void
    {
        $this->client->update(['avec_alcool' => false]);

        try {
            $this->buquer([['id' => $this->kro->id, 'qte' => 1], ['id' => $this->coca->id, 'qte' => 1]]);
            $this->fail('La Kro aurait dû être refusée.');
        } catch (BuquageRefuse $e) {
            $this->assertSame('Produit refusé pour ce compte : Kro.', $e->getMessage());
            $this->assertStringNotContainsString('alcool', $e->getMessage());
        }

        // Le reste du panier passe.
        $this->buquer([['id' => $this->coca->id, 'qte' => 1]]);
        $this->assertSame(1850, $this->journal->solde(Entite::Asso, $this->client->id));
    }

    public function test_une_conso_d_un_autre_bar_ou_masquee_est_refusee(): void
    {
        $ailleurs = Produit::factory()->create();
        $masquee = Produit::factory()->create(['pians_id' => $this->bar->id, 'actif' => false]);

        foreach ([$ailleurs, $masquee] as $produit) {
            try {
                $this->buquer([['id' => $produit->id, 'qte' => 1]]);
                $this->fail('La conso aurait dû être refusée.');
            } catch (BuquageRefuse) {
            }
        }

        $this->assertSame(2000, $this->journal->solde(Entite::Asso, $this->client->id));
    }

    public function test_le_montant_maximum_par_buquage_est_un_reglage(): void
    {
        Reglages::definir('caisse.montant_max_centimes', 500, null);

        $this->expectExceptionMessage('Montant trop élevé');
        $this->buquer([['id' => $this->kro->id, 'qte' => 3]]);
    }

    public function test_le_decouvert_est_applique_par_le_journal(): void
    {
        $cher = Produit::factory()->create(['pians_id' => $this->bar->id, 'prix_centimes' => 4000]);
        $this->buquer([['id' => $cher->id, 'qte' => 1]]); // 20 € → −20 €

        $this->expectException(SoldeInsuffisant::class);
        $this->buquer([['id' => $cher->id, 'qte' => 1]]); // → −60 €, sous −50 €
    }

    public function test_le_mode_absence_bloque_le_buquage(): void
    {
        $this->journal->changerModeAbsence(Entite::Asso, $this->client->id, true);

        $this->expectException(CompteEnAbsence::class);
        $this->buquer([['id' => $this->kro->id, 'qte' => 1]]);
    }

    public function test_un_bar_mp_debite_le_compte_mp_et_y_garde_le_detail(): void
    {
        $barMp = Pians::factory()->mp()->create();
        $biere = Produit::factory()->alcoolisee()->create(['pians_id' => $barMp->id, 'prix_centimes' => 200]);
        $this->donnerRole($this->serveur, [Permission::Buquer], $barMp);
        $this->journal->ouvrirCompte(Entite::Mp, $this->client->id);
        $this->crediter($this->client, 1000, Entite::Mp);

        $m = $this->buqueur->buquer($barMp, $this->client, [['id' => $biere->id, 'qte' => 1]], $this->serveur, null, (string) Str::uuid());

        $this->assertSame(Entite::Mp, $m->entite);
        $this->assertSame(800, $this->journal->solde(Entite::Mp, $this->client->id));
        $this->assertSame(2000, $this->journal->solde(Entite::Asso, $this->client->id));
        $this->assertSame(1, $m->lignes()->count());
    }

    // --- Annulation (§ 3.3) ------------------------------------------------

    public function test_le_serveur_annule_sans_motif_dans_les_premieres_secondes(): void
    {
        $m = $this->buquer([['id' => $this->kro->id, 'qte' => 1]]);
        $this->travel(5)->seconds();

        $annulation = $this->buqueur->annuler($m, $this->serveur);

        $this->assertSame(250, $annulation->montant_centimes);
        $this->assertSame(2000, $this->journal->solde(Entite::Asso, $this->client->id));
        $this->assertSame(1, Historique::where('action', 'buquage.annule')->count());
    }

    public function test_apres_quelques_secondes_le_serveur_doit_donner_un_motif(): void
    {
        $m = $this->buquer([['id' => $this->kro->id, 'qte' => 1]]);
        $this->travel(2)->minutes();

        try {
            $this->buqueur->annuler($m, $this->serveur);
            $this->fail('Un motif aurait dû être demandé.');
        } catch (BuquageRefuse $e) {
            $this->assertStringContainsString('motif', $e->getMessage());
        }

        $this->buqueur->annuler($m, $this->serveur, 'Mauvais client');
        $this->assertSame(2000, $this->journal->solde(Entite::Asso, $this->client->id));
    }

    public function test_apres_le_delai_le_serveur_ne_peut_plus_annuler(): void
    {
        $m = $this->buquer([['id' => $this->kro->id, 'qte' => 1]]);
        $this->travel(16)->minutes();

        $this->expectExceptionMessage('Délai dépassé');
        $this->buqueur->annuler($m, $this->serveur, 'Trop tard');
    }

    public function test_un_zident_annule_a_tout_moment_avec_un_motif(): void
    {
        $zident = Pg::factory()->create();
        $this->donnerRole($zident, [Permission::Buquer, Permission::AnnulerHorsDelai], $this->bar);
        $m = $this->buquer([['id' => $this->kro->id, 'qte' => 1]]);
        $this->travel(3)->hours();

        $this->buqueur->annuler($m, $zident, 'Erreur de conso');

        $this->assertSame(2000, $this->journal->solde(Entite::Asso, $this->client->id));
    }

    public function test_un_autre_serveur_ne_peut_pas_annuler(): void
    {
        $autre = Pg::factory()->create();
        $this->donnerRole($autre, [Permission::Buquer], $this->bar);
        $m = $this->buquer([['id' => $this->kro->id, 'qte' => 1]]);

        $this->expectException(BuquageRefuse::class);
        $this->buqueur->annuler($m, $autre, 'Pas à moi');
    }

    public function test_un_buquage_ne_s_annule_qu_une_fois(): void
    {
        $m = $this->buquer([['id' => $this->kro->id, 'qte' => 1]]);
        $this->buqueur->annuler($m, $this->serveur);

        $this->expectExceptionMessage('déjà été annulé');
        $this->buqueur->annuler($m, $this->serveur);
    }

    // --- Suggestions ---------------------------------------------------------

    public function test_comme_d_habitude_reprend_le_dernier_buquage_non_annule(): void
    {
        $this->buquer([['id' => $this->kro->id, 'qte' => 2]]);
        $annule = $this->buquer([['id' => $this->coca->id, 'qte' => 1]]);
        $this->buqueur->annuler($annule, $this->serveur);

        $this->assertSame([['id' => $this->kro->id, 'qte' => 2]], app(Suggestions::class)->commeDHabitude($this->client, $this->bar));
    }

    public function test_les_plus_vendus_a_cette_heure(): void
    {
        $this->buquer([['id' => $this->coca->id, 'qte' => 3]]);
        $this->buquer([['id' => $this->kro->id, 'qte' => 1]]);

        $this->assertSame([$this->coca->id, $this->kro->id], app(Suggestions::class)->plusVendusMaintenant($this->bar));
    }
}
