<?php

namespace Tests\Feature\Migration;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\AncienBuquage;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Argent\TotalConsomme;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Historique\Historique;
use App\Domaines\Migration\MigrationBuqueur;
use App\Domaines\Pians\Pians;
use App\Livewire\Contestations\Mes;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/**
 * Migration de l'ancienne base du Buqueur. L'ancienne base est recréée ici
 * avec quelques lignes INVENTÉES (jamais de vraies données : dépôt public).
 * Seules les colonnes lues par la migration sont reproduites.
 */
class MigrationBuqueurTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $schema = Schema::connection(MigrationBuqueur::CONNEXION);
        $schema->dropIfExists('buquage');
        $schema->dropIfExists('pg');
        $schema->dropIfExists('users');

        $schema->create('users', function (Blueprint $t) {
            $t->integer('id_pians', true);
            $t->string('username');
            $t->string('password');
            $t->string('pians_description');
            $t->integer('harpagserie')->default(1);
        });

        $schema->create('pg', function (Blueprint $t) {
            $t->integer('id_pg', true);
            $t->string('buque');
            $t->string('fams');
            $t->string('tbk');
            $t->string('username')->default('');
            $t->string('password')->default('');
            $t->integer('proms');
            $t->integer('droit_qveur')->default(1);
            $t->float('solde_compte_1');
            $t->float('solde_compte_2');
            $t->boolean('compte_1_zk')->default(false);
            $t->boolean('compte_2_zk')->default(false);
            $t->boolean('autorise_debits')->default(true);
            $t->dateTime('zkage_jusqua')->nullable();
        });

        $schema->create('buquage', function (Blueprint $t) {
            $t->integer('id_buquage', true);
            $t->integer('id_pg');
            $t->integer('id_pians');
            $t->float('montant');
            $t->text('description')->nullable();
            $t->dateTime('date')->default('2025-03-01 12:00:00');
            $t->float('volume_ml')->nullable();
        });

        $ancienne = DB::connection(MigrationBuqueur::CONNEXION);
        $ancienne->table('users')->insert([
            ['id_pians' => 1, 'username' => 'bar-test', 'password' => 'x', 'pians_description' => 'Bar de test', 'harpagserie' => 1],
            ['id_pians' => 2, 'username' => 'service-test', 'password' => 'x', 'pians_description' => 'Service MP de test', 'harpagserie' => 2],
        ]);
        $ancienne->table('pg')->insert([
            // Un PG ordinaire, avec des soldes sur les deux comptes.
            ['id_pg' => 10, 'buque' => 'Chacal', 'fams' => '12', 'tbk' => 'Cl', 'proms' => 225, 'droit_qveur' => 1, 'solde_compte_1' => 12.5, 'solde_compte_2' => 3.2, 'compte_1_zk' => 0, 'compte_2_zk' => 0, 'autorise_debits' => 1, 'zkage_jusqua' => null],
            // ZK sur le compte 1, sans alcool, très en négatif, solde à fraction de centime.
            ['id_pg' => 11, 'buque' => 'Pinpin', 'fams' => '34-56', 'tbk' => 'Cl', 'proms' => 224, 'droit_qveur' => 0, 'solde_compte_1' => -120.456, 'solde_compte_2' => 0, 'compte_1_zk' => 1, 'compte_2_zk' => 0, 'autorise_debits' => 1, 'zkage_jusqua' => null],
            // Soldes nuls, mais déjà buqué par le service MP : compte MP ouvert à 0.
            ['id_pg' => 12, 'buque' => 'Kro', 'fams' => '7', 'tbk' => 'Ai', 'proms' => 0, 'droit_qveur' => 1, 'solde_compte_1' => 0, 'solde_compte_2' => 0, 'compte_1_zk' => 0, 'compte_2_zk' => 0, 'autorise_debits' => 0, 'zkage_jusqua' => null],
        ]);
        $ancienne->table('buquage')->insert([
            ['id_pg' => 12, 'id_pians' => 2, 'montant' => -2],
            ['id_pg' => 12, 'id_pians' => 2, 'montant' => 2],
        ]);
    }

    public function test_l_identifiant_et_le_mot_de_passe_sont_repris_haches(): void
    {
        $empreinte = str_replace('$2y$', '$2a$', password_hash('deja-hache', PASSWORD_BCRYPT, ['cost' => 5]));
        $ancienne = DB::connection(MigrationBuqueur::CONNEXION);
        $ancienne->table('pg')->where('id_pg', 10)->update(['username' => 'en-clair', 'password' => 'secret-fictif']);
        $ancienne->table('pg')->where('id_pg', 11)->update(['username' => 'hache', 'password' => $empreinte]);

        $this->migrer();

        $enClair = Pg::where('ancien_id', 10)->firstOrFail();
        $this->assertSame('en-clair', $enClair->identifiant);
        $this->assertNotSame('secret-fictif', $enClair->password);
        $this->assertTrue(Hash::check('secret-fictif', $enClair->password));

        $hache = Pg::where('ancien_id', 11)->firstOrFail();
        $this->assertTrue(password_verify('deja-hache', $hache->password));
        $this->assertStringStartsWith('$2y$05$', $hache->password);

        $sans = Pg::where('ancien_id', 12)->firstOrFail();
        $this->assertNull($sans->identifiant);
        $this->assertNull($sans->password);
    }

    public function test_l_historique_est_repris_sans_toucher_aux_soldes(): void
    {
        $ancienne = DB::connection(MigrationBuqueur::CONNEXION);
        $ancienne->table('buquage')->delete();
        $ancienne->table('buquage')->insert([
            ['id_pg' => 10, 'id_pians' => 1, 'montant' => -2.5, 'description' => '1 x Pinte', 'date' => '2024-07-01 22:00:00', 'volume_ml' => 500],
            ['id_pg' => 10, 'id_pians' => 1, 'montant' => 20, 'description' => 'Appro', 'date' => '2024-07-02 12:00:00', 'volume_ml' => null],
            ['id_pg' => 10, 'id_pians' => 1, 'montant' => 0, 'description' => 'ANNULE : -3χ : 1 x Pinte', 'date' => '2024-07-03 12:00:00', 'volume_ml' => 500],
            ['id_pg' => 10, 'id_pians' => 2, 'montant' => -1, 'description' => 'Café', 'date' => '2024-12-01 12:00:00', 'volume_ml' => 0],
            ['id_pg' => 999, 'id_pians' => 1, 'montant' => -1, 'description' => 'PG disparu', 'date' => '2024-12-01 12:00:00', 'volume_ml' => 0],
        ]);

        $rapport = $this->migrer();

        $pg = Pg::where('ancien_id', 10)->firstOrFail();
        $this->assertSame(5, $rapport->historiqueLues);
        $this->assertSame(1, $rapport->historiqueSansPg);
        $this->assertSame([1 => 3, 2 => 1], $rapport->historiqueLignes);
        // Le solde reste celui de l'ancienne base, pas la somme de l'historique.
        $this->assertSame(1250, app(Journal::class)->solde(Entite::Asso, $pg->id));
        $this->assertSame(320, app(Journal::class)->solde(Entite::Mp, $pg->id));
        $this->assertSame(['centimes' => 250, 'centilitres' => 50], app(TotalConsomme::class)->duPg(Entite::Asso, $pg->id));
        $this->assertSame(['centimes' => 100, 'centilitres' => 0], app(TotalConsomme::class)->duPg(Entite::Mp, $pg->id));
        // Heure d'été de Paris → UTC.
        $this->assertSame('2024-07-01 20:00:00', AncienBuquage::de(Entite::Asso)->orderBy('effectue_le')->firstOrFail()->effectue_le->format('Y-m-d H:i:s'));

        $this->actingAs($pg);
        Livewire::test(Mes::class)->assertSee('1 x Pinte')->assertSee('Café');
    }

    public function test_l_essai_a_blanc_ne_garde_pas_d_historique(): void
    {
        $rapport = $this->migrer(essai: true);

        $this->assertSame(2, $rapport->historiqueLues);
        $this->assertSame(0, AncienBuquage::de(Entite::Asso)->count());
        $this->assertSame(0, AncienBuquage::de(Entite::Mp)->count());
    }

    private function migrer(bool $essai = false, ?string $csv = null)
    {
        return app(MigrationBuqueur::class)->executer($essai, $csv);
    }

    public function test_l_essai_a_blanc_n_enregistre_rien(): void
    {
        $rapport = $this->migrer(essai: true);

        $this->assertSame(3, $rapport->pgCrees);
        $this->assertSame(2, $rapport->piansCrees);
        $this->assertSame(0, Pg::whereNotNull('ancien_id')->count());
        $this->assertSame(0, Pians::count());
        $this->assertSame(0, Mouvement::de(Entite::Asso)->count());
        $this->assertSame(0, Mouvement::de(Entite::Mp)->count());
    }

    public function test_les_pians_gardent_leur_entite(): void
    {
        $this->migrer();

        $bar = Pians::where('ancien_id', 1)->firstOrFail();
        $this->assertSame('Bar de test', $bar->nom);
        $this->assertSame(Entite::Asso, $bar->entite);
        $this->assertSame(Entite::Mp, Pians::where('ancien_id', 2)->firstOrFail()->entite);
    }

    public function test_les_pg_sont_repris_sans_prenom_nom_ni_mail(): void
    {
        $this->migrer();

        $chacal = Pg::where('ancien_id', 10)->firstOrFail();
        $this->assertSame(['Chacal', '12', 'Cl', '225'], [$chacal->buque, $chacal->fams, $chacal->tbk, $chacal->promo]);
        $this->assertNull($chacal->prenom);
        $this->assertNull($chacal->email);
        $this->assertNull($chacal->getAuthPassword());
        $this->assertSame(EtatCompte::Actif, $chacal->etat);
        $this->assertTrue($chacal->avec_alcool);
        $this->assertSame('Chacal 12 Cl225', $chacal->nomAffiche());
        $this->assertSame('CH', $chacal->initiales());

        $this->assertNull(Pg::where('ancien_id', 12)->value('promo'), 'Promo 0 = inconnue');
        $this->assertTrue(Historique::where('action', 'compte.migre')->where('sujet_id', $chacal->id)->exists());
    }

    public function test_un_pg_de_kin_est_repris_dans_ai(): void
    {
        DB::connection(MigrationBuqueur::CONNEXION)->table('pg')->where('id_pg', 10)->update(['tbk' => 'KIN']);

        $this->migrer();

        $this->assertSame('Ai', Pg::where('ancien_id', 10)->value('tbk'));
    }

    public function test_les_zk_et_les_debits_interdits_sont_bloques(): void
    {
        $this->migrer();

        $pinpin = Pg::where('ancien_id', 11)->firstOrFail();
        $this->assertSame([Entite::Asso], $pinpin->comptesZk(), 'ZK sur le compte 1 seulement.');
        $this->assertStringContainsString('ZK', $pinpin->motifZk(Entite::Asso));
        $this->assertFalse($pinpin->avec_alcool);

        $this->assertSame(Entite::cases(), Pg::where('ancien_id', 12)->firstOrFail()->comptesZk(), 'Débits interdits : les deux comptes.');
    }

    public function test_les_soldes_sont_repris_en_report_a_nouveau_au_centime(): void
    {
        $rapport = $this->migrer();
        $journal = app(Journal::class);

        $chacal = Pg::where('ancien_id', 10)->value('id');
        $pinpin = Pg::where('ancien_id', 11)->value('id');
        $kro = Pg::where('ancien_id', 12)->value('id');

        $this->assertSame(1250, $journal->solde(Entite::Asso, $chacal));
        $this->assertSame(320, $journal->solde(Entite::Mp, $chacal));

        // -120,456 € : arrondi au centime, et repris même sous le découvert.
        $this->assertSame(-12046, $journal->solde(Entite::Asso, $pinpin));
        $this->assertNull($journal->solde(Entite::Mp, $pinpin), 'Pas de compte MP sans solde ni activité');
        $this->assertSame(1, $rapport->soldesArrondis);
        $this->assertSame(1, $rapport->sousLeDecouvert[Entite::Asso->value]);

        // Soldes nuls : comptes ouverts, aucun mouvement.
        $this->assertSame(0, $journal->solde(Entite::Asso, $kro));
        $this->assertSame(0, $journal->solde(Entite::Mp, $kro));
        $this->assertSame(0, Mouvement::de(Entite::Asso)->where('pg_id', $kro)->count());

        $mouvement = Mouvement::de(Entite::Asso)->where('pg_id', $chacal)->sole();
        $this->assertSame(TypeMouvement::ReportANouveau, $mouvement->type);
        $this->assertSame(Canal::Migration, $mouvement->canal);

        $this->assertSame(1250 - 12046, $rapport->totalNouveauCentimes[Entite::Asso->value]);
        $this->assertSame(320, $rapport->totalNouveauCentimes[Entite::Mp->value]);
        $this->assertTrue($rapport->totauxIdentiques());
        // Contrôle indépendant : la somme faite par l'ancienne base (12,5 − 120,456 = −107,956 €).
        $this->assertSame(-10796, $rapport->sommeAncienneBaseCentimes[Entite::Asso->value]);
        $this->assertSame(320, $rapport->sommeAncienneBaseCentimes[Entite::Mp->value]);
        $this->assertStringNotContainsString('s\'écarte', implode(' ', $rapport->avertissements));
        $this->assertSame([], $journal->ecarts(Entite::Asso));
        $this->assertSame([], $journal->ecarts(Entite::Mp));
    }

    public function test_la_migration_ne_se_fait_qu_une_fois(): void
    {
        $this->migrer();

        $this->expectException(RuntimeException::class);
        $this->migrer();
    }

    public function test_une_erreur_n_enregistre_rien(): void
    {
        DB::connection(MigrationBuqueur::CONNEXION)->table('users')->insert(
            ['id_pians' => 3, 'username' => 'inconnu', 'password' => 'x', 'pians_description' => 'Série inconnue', 'harpagserie' => 9],
        );

        try {
            $this->migrer();
            $this->fail('La migration aurait dû échouer.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('harpagserie', $e->getMessage());
        }

        $this->assertSame(0, Pians::count());
        $this->assertSame(0, Pg::whereNotNull('ancien_id')->count());
    }

    public function test_le_csv_complete_prenom_nom_et_mail(): void
    {
        Pg::factory()->create(['email' => 'deja.pris@example.test']);

        $csv = "Buque;Fam's;Promo;Prénom;Nom;Mail\n"
            ."chacal;12;225;Camille;Test;camille.test@example.test\n"
            ."Pinpin;34-56;224;Dominique;Essai;pas-un-mail\n"
            ."Kro;7;;Alex;Fictif;deja.pris@example.test\n"
            ."Inconnu;99;225;Personne;Nulle;personne@example.test\n";

        $rapport = $this->migrer(csv: $csv);

        $chacal = Pg::where('ancien_id', 10)->firstOrFail();
        $this->assertSame(['Camille', 'Test', 'camille.test@example.test'], [$chacal->prenom, $chacal->nom, $chacal->email]);

        $pinpin = Pg::where('ancien_id', 11)->firstOrFail();
        $this->assertSame('Dominique', $pinpin->prenom);
        $this->assertNull($pinpin->email, 'Mail invalide non repris');

        $this->assertNull(Pg::where('ancien_id', 12)->value('email'), 'Mail déjà utilisé non repris');

        $this->assertSame(3, $rapport->pgCompletesParCsv);
        $this->assertCount(3, $rapport->avertissements);
        $this->assertStringContainsString('ligne 5', $rapport->avertissements[2]);
    }

    public function test_la_commande_fait_un_essai_par_defaut(): void
    {
        $this->artisan('mytbk:migrer-buqueur')
            ->expectsOutputToContain('Essai à blanc')
            ->assertSuccessful();

        $this->assertSame(0, Pg::whereNotNull('ancien_id')->count());

        $this->artisan('mytbk:migrer-buqueur', ['--confirmer' => true])
            ->expectsOutputToContain('Migration enregistrée')
            ->assertSuccessful();

        $this->assertSame(3, Pg::whereNotNull('ancien_id')->count());

        $this->artisan('mytbk:migrer-buqueur', ['--confirmer' => true])
            ->expectsOutputToContain('déjà été faite')
            ->assertFailed();
    }

    public function test_le_rapport_donne_la_somme_faite_par_l_ancienne_base_elle_meme(): void
    {
        $rapport = $this->migrer(essai: true);

        $this->assertSame($rapport->totalAncienCentimes, $rapport->sommeAncienneBaseCentimes);
        $this->artisan('mytbk:migrer-buqueur')->expectsOutputToContain('Somme de l’ancienne base (SQL)')->assertSuccessful();
    }
}
