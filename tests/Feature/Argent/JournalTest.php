<?php

namespace Tests\Feature\Argent;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Exceptions\OperationRefusee;
use App\Domaines\Argent\Exceptions\SoldeInsuffisant;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\LigneBuquage;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\Solde;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Pians\Pians;
use App\Domaines\Reglages\Reglages;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

/**
 * Règles d'argent du journal comptable (§ 3 et § 11).
 * Toute modification de App\Domaines\Argent doit garder ces tests verts.
 */
class JournalTest extends TestCase
{
    use RefreshDatabase;

    private Journal $journal;

    private Pg $pg;

    protected function setUp(): void
    {
        parent::setUp();
        $this->journal = app(Journal::class);
        $this->pg = Pg::factory()->create();
        $this->journal->ouvrirCompte(Entite::Asso, $this->pg->id);
        $this->journal->ouvrirCompte(Entite::Mp, $this->pg->id);
    }

    private function ecriture(int $montant, TypeMouvement $type = TypeMouvement::Conso, Entite $entite = Entite::Asso, array $plus = []): NouvelleEcriture
    {
        return new NouvelleEcriture(...[
            'entite' => $entite,
            'pgId' => $this->pg->id,
            'type' => $type,
            'montantCentimes' => $montant,
            'canal' => Canal::Caisse,
            ...$plus,
        ]);
    }

    private function crediter(int $montant, Entite $entite = Entite::Asso): Mouvement
    {
        $type = $entite === Entite::Asso ? TypeMouvement::RechargeCb : TypeMouvement::ApproEspeces;

        return $this->journal->enregistrer($this->ecriture($montant, $type, $entite));
    }

    public function test_le_solde_suit_les_mouvements(): void
    {
        $this->crediter(2000);
        $this->journal->enregistrer($this->ecriture(-250));
        $this->journal->enregistrer($this->ecriture(-300));

        $this->assertSame(1450, $this->journal->solde(Entite::Asso, $this->pg->id));
        $this->assertSame(1450, $this->journal->soldeRecalcule(Entite::Asso, $this->pg->id));
        $this->assertSame(3, Mouvement::de(Entite::Asso)->where('pg_id', $this->pg->id)->count());
    }

    public function test_un_mouvement_garde_qui_a_servi_et_pour_quel_bar(): void
    {
        $serveur = Pg::factory()->create();
        $bar = Pians::factory()->create();
        $this->crediter(1000);

        $m = $this->journal->enregistrer($this->ecriture(-250, plus: ['operateurPgId' => $serveur->id, 'piansId' => $bar->id]));

        $this->assertSame($serveur->id, $m->fresh()->operateur_pg_id);
        $this->assertSame($bar->id, $m->fresh()->pians_id);
        $this->assertNotNull($m->fresh()->enregistre_le);
    }

    public function test_un_mouvement_de_zero_est_refuse(): void
    {
        $this->expectException(OperationRefusee::class);
        $this->journal->enregistrer($this->ecriture(0));
    }

    public function test_le_sens_du_montant_doit_correspondre_au_type(): void
    {
        $this->expectException(OperationRefusee::class);
        $this->journal->enregistrer($this->ecriture(500, TypeMouvement::Conso));
    }

    public function test_une_recharge_ne_peut_pas_etre_un_debit(): void
    {
        $this->expectException(OperationRefusee::class);
        $this->journal->enregistrer($this->ecriture(-500, TypeMouvement::RechargeCb));
    }

    public function test_decouvert_autorise_jusqu_a_moins_50_euros(): void
    {
        $this->crediter(50); // 0,50 €

        // L'ancienne faille : avec 0,50 € on pouvait prendre 5 € et finir à −4,50 €,
        // puis continuer. Ici, on peut descendre jusqu'à −50 € pile, pas plus bas.
        $this->journal->enregistrer($this->ecriture(-5050));
        $this->assertSame(-5000, $this->journal->solde(Entite::Asso, $this->pg->id));

        try {
            $this->journal->enregistrer($this->ecriture(-1));
            $this->fail('Le débit sous le découvert aurait dû être refusé.');
        } catch (SoldeInsuffisant) {
        }

        $this->assertSame(-5000, $this->journal->solde(Entite::Asso, $this->pg->id));
        $this->assertSame(2, Mouvement::de(Entite::Asso)->count());
    }

    public function test_le_decouvert_vient_des_reglages(): void
    {
        Reglages::definir('argent.decouvert_asso_centimes', 1000, null);

        $this->expectException(SoldeInsuffisant::class);
        $this->journal->enregistrer($this->ecriture(-1001));
    }

    public function test_seule_l_exception_explicite_passe_sous_le_decouvert(): void
    {
        $this->journal->enregistrer($this->ecriture(-9000, TypeMouvement::Remboursement, plus: ['autoriserSousLeDecouvert' => true]));

        $this->assertSame(-9000, $this->journal->solde(Entite::Asso, $this->pg->id));
    }

    public function test_les_deux_entites_sont_separees_et_dans_deux_bases(): void
    {
        $this->crediter(1000, Entite::Asso);
        $this->crediter(300, Entite::Mp);

        $this->assertSame(1000, $this->journal->solde(Entite::Asso, $this->pg->id));
        $this->assertSame(300, $this->journal->solde(Entite::Mp, $this->pg->id));

        // Le mouvement MP est dans la base MP, et nulle part ailleurs.
        $this->assertSame(1, DB::connection('mp')->table('mouvements')->count());
        $this->assertSame(1, DB::connection(config('database.default'))->table('mouvements')->count());
        $this->assertNotSame(
            DB::connection('mp')->getDatabaseName(),
            DB::connection(config('database.default'))->getDatabaseName(),
        );
    }

    public function test_un_bar_asso_ne_debite_jamais_le_compte_mp(): void
    {
        $barAsso = Pians::factory()->create();
        $this->crediter(1000, Entite::Mp);

        $this->expectException(OperationRefusee::class);
        $this->journal->enregistrer($this->ecriture(-100, entite: Entite::Mp, plus: ['piansId' => $barAsso->id]));
    }

    public function test_un_service_mp_ne_debite_jamais_le_compte_asso(): void
    {
        $serviceMp = Pians::factory()->mp()->create();
        $this->crediter(1000, Entite::Asso);

        $this->expectException(OperationRefusee::class);
        $this->journal->enregistrer($this->ecriture(-100, entite: Entite::Asso, plus: ['piansId' => $serviceMp->id]));
    }

    public function test_aucune_recharge_cb_sur_le_compte_mp(): void
    {
        $this->expectException(OperationRefusee::class);
        $this->journal->enregistrer($this->ecriture(1000, TypeMouvement::RechargeCb, Entite::Mp));
    }

    public function test_pas_de_mouvement_sans_compte_dans_l_entite(): void
    {
        $autre = Pg::factory()->create();
        $this->journal->ouvrirCompte(Entite::Asso, $autre->id);

        $this->expectException(OperationRefusee::class);
        $this->journal->enregistrer(new NouvelleEcriture(Entite::Mp, $autre->id, TypeMouvement::ApproEspeces, 500, Canal::Caisse));
    }

    public function test_un_double_envoi_n_est_enregistre_qu_une_fois(): void
    {
        $this->crediter(1000);
        $uuid = '7d1f0b9e-2f7a-4a39-9c1c-1b2a3c4d5e6f';

        $premier = $this->journal->enregistrer($this->ecriture(-250, plus: ['uuid' => $uuid]));
        $second = $this->journal->enregistrer($this->ecriture(-250, plus: ['uuid' => $uuid]));

        $this->assertSame($premier->id, $second->id);
        $this->assertSame(750, $this->journal->solde(Entite::Asso, $this->pg->id));
    }

    public function test_un_uuid_reutilise_pour_une_autre_operation_est_refuse(): void
    {
        $this->crediter(1000);
        $uuid = '7d1f0b9e-2f7a-4a39-9c1c-1b2a3c4d5e6f';
        $this->journal->enregistrer($this->ecriture(-250, plus: ['uuid' => $uuid]));

        $this->expectException(OperationRefusee::class);
        $this->journal->enregistrer($this->ecriture(-400, plus: ['uuid' => $uuid]));
    }

    public function test_une_annulation_est_une_contre_ecriture(): void
    {
        $this->crediter(1000);
        $conso = $this->journal->enregistrer($this->ecriture(-250, plus: ['motif' => '2 Kro']));

        $annulation = $this->journal->annuler($conso, Canal::Caisse, null, 'Erreur de conso');

        $this->assertSame(250, $annulation->montant_centimes);
        $this->assertSame(TypeMouvement::Annulation, $annulation->type);
        $this->assertSame($conso->id, $annulation->fresh()->annule_mouvement_id);
        // La ligne d'origine n'a pas bougé.
        $this->assertSame(-250, $conso->fresh()->montant_centimes);
        $this->assertSame('2 Kro', $conso->fresh()->motif);
        $this->assertSame(1000, $this->journal->solde(Entite::Asso, $this->pg->id));
    }

    public function test_une_annulation_ne_compte_qu_une_fois(): void
    {
        $this->crediter(1000);
        $conso = $this->journal->enregistrer($this->ecriture(-250));
        $this->journal->annuler($conso, Canal::Caisse, null);

        try {
            $this->journal->annuler($conso, Canal::Caisse, null);
            $this->fail('La seconde annulation aurait dû être refusée.');
        } catch (OperationRefusee) {
        }

        $this->assertSame(1000, $this->journal->solde(Entite::Asso, $this->pg->id));
    }

    public function test_la_base_refuse_deux_contre_ecritures_du_meme_mouvement(): void
    {
        // Même si deux annulations simultanées passaient la première
        // vérification, la contrainte d'unicité en base bloque la seconde.
        $this->crediter(1000);
        $conso = $this->journal->enregistrer($this->ecriture(-250));
        $this->journal->annuler($conso, Canal::Caisse, null);

        $this->expectException(QueryException::class);
        DB::table('mouvements')->insert([
            'uuid' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', 'entite' => 1, 'pg_id' => $this->pg->id, 'type' => 'annulation',
            'montant_centimes' => 250, 'canal' => 'caisse', 'annule_mouvement_id' => $conso->id,
            'effectue_le' => now(), 'enregistre_le' => now(),
        ]);
    }

    public function test_on_n_annule_pas_une_annulation(): void
    {
        $this->crediter(1000);
        $conso = $this->journal->enregistrer($this->ecriture(-250));
        $annulation = $this->journal->annuler($conso, Canal::Caisse, null);

        $this->expectException(OperationRefusee::class);
        $this->journal->annuler($annulation, Canal::Caisse, null);
    }

    public function test_un_mouvement_ne_se_modifie_jamais(): void
    {
        $m = $this->crediter(1000);

        $this->expectException(LogicException::class);
        $m->update(['montant_centimes' => 99999]);
    }

    public function test_un_mouvement_ne_se_supprime_jamais(): void
    {
        $m = $this->crediter(1000);

        $this->expectException(LogicException::class);
        $m->delete();
    }

    public function test_somme_des_soldes_egale_somme_des_mouvements(): void
    {
        $autre = Pg::factory()->create();
        $this->journal->ouvrirCompte(Entite::Asso, $autre->id);
        $this->crediter(1000);
        $this->journal->enregistrer(new NouvelleEcriture(Entite::Asso, $autre->id, TypeMouvement::RechargeCb, 2000, Canal::Prestataire));
        $this->journal->enregistrer($this->ecriture(-300));

        $this->assertSame([], $this->journal->ecarts(Entite::Asso));
        $this->assertSame([], $this->journal->ecarts(Entite::Mp));
        $this->assertSame(
            (int) Solde::de(Entite::Asso)->sum('solde_centimes'),
            (int) Mouvement::de(Entite::Asso)->sum('montant_centimes'),
        );
    }

    public function test_un_solde_trafique_est_detecte(): void
    {
        $this->crediter(1000);
        Solde::de(Entite::Asso)->whereKey($this->pg->id)->update(['solde_centimes' => 5000]);

        $ecarts = $this->journal->ecarts(Entite::Asso);

        $this->assertCount(1, $ecarts);
        $this->assertSame(['pg_id' => $this->pg->id, 'en_cache' => 5000, 'recalcule' => 1000], $ecarts[0]);
        $this->artisan('mytbk:verifier-soldes')->assertFailed();
    }

    public function test_la_commande_de_verification_passe_quand_tout_va_bien(): void
    {
        $this->crediter(1000);
        $this->artisan('mytbk:verifier-soldes')->assertSuccessful();
    }

    // --- Détail d'un buquage (règle 11) -----------------------------------

    public function test_le_detail_d_un_buquage_doit_correspondre_au_montant(): void
    {
        $this->crediter(1000);
        $lignes = [new LigneBuquage(null, 'Kro', 2, 250)];

        try {
            $this->journal->enregistrer($this->ecriture(-400, plus: ['lignes' => $lignes]));
            $this->fail('Un détail faux aurait dû être refusé.');
        } catch (OperationRefusee) {
        }

        $m = $this->journal->enregistrer($this->ecriture(-500, plus: ['lignes' => $lignes]));
        $this->assertSame(1, $m->lignes()->count());
        $this->assertSame(500, $this->journal->solde(Entite::Asso, $this->pg->id));
    }

    public function test_seule_une_conso_a_un_detail_de_buquage(): void
    {
        $this->expectException(OperationRefusee::class);
        $this->journal->enregistrer($this->ecriture(500, TypeMouvement::RechargeCb, plus: ['lignes' => [new LigneBuquage(null, 'Kro', 2, 250)]]));
    }

    public function test_le_detail_d_un_buquage_refuse_n_est_pas_enregistre(): void
    {
        try {
            $this->journal->enregistrer($this->ecriture(-10000, plus: ['lignes' => [new LigneBuquage(null, 'Fût', 1, 10000)]]));
        } catch (SoldeInsuffisant) {
        }

        $this->assertSame(0, DB::table('buquage_lignes')->count());
    }

    public function test_la_verification_lit_soldes_et_mouvements_au_meme_instant(): void
    {
        // Sur MariaDB, un buquage enregistré entre la lecture des mouvements
        // et celle des soldes était pris pour un écart (fausse alerte de
        // mytbk:verifier-soldes). Les deux lectures sont dans une transaction.
        $this->crediter(1000);

        $niveaux = [];
        DB::listen(function ($requete) use (&$niveaux) {
            if (preg_match('/from .(mouvements|soldes)./', $requete->sql)) {
                $niveaux[] = $requete->connection->transactionLevel();
            }
        });

        foreach (Entite::cases() as $entite) {
            $dehors = DB::connection($entite->connexion())->transactionLevel();
            $niveaux = [];

            $this->assertSame([], $this->journal->ecarts($entite));
            $this->assertSame([$dehors + 1, $dehors + 1], $niveaux, $entite->libelle());
        }
    }
}
