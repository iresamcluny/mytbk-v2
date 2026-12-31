<?php

namespace Tests\Feature\Annuaire;

use App\Domaines\Annuaire\BienvenueNotification;
use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\GestionComptes;
use App\Domaines\Annuaire\Groupe;
use App\Domaines\Annuaire\ImportComptes;
use App\Domaines\Annuaire\ImportDeComptes;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\Solde;
use App\Domaines\Argent\TypeMouvement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Tests\TestCase;

/**
 * Création de comptes en masse par import CSV (§ 2.5).
 */
class ImportComptesTest extends TestCase
{
    use RefreshDatabase;

    private ImportDeComptes $import;

    private Pg $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->import = app(ImportDeComptes::class);
        $this->admin = $this->adminIresam();
    }

    private function csv(array $lignes): string
    {
        return "Nom;Prénom;Buque;Fam's;Promo;Tabagn's;Mail;Entités;Groupe\n".implode("\n", $lignes)."\n";
    }

    public function test_le_modele_telechargeable_s_importe_tel_quel(): void
    {
        $apercu = $this->import->apercu(ImportDeComptes::modeleCsv());

        $this->assertNull($apercu['erreur_globale']);
        $this->assertSame(1, $apercu['totaux']['lignes']);
        $this->assertSame(0, $apercu['totaux']['erreurs']);
    }

    public function test_les_lignes_vides_laissees_par_excel_ne_bloquent_pas_l_import(): void
    {
        $apercu = $this->import->apercu($this->csv([
            'Dupont;Jean;Machin;92-123;225;Cl;jean.dupont@example.test;asso;',
            ';;;;;;;;',
            ' ; ;;;;;;;',
        ]));

        $this->assertSame(['lignes' => 1, 'ok' => 1, 'avertissements' => 0, 'erreurs' => 0], $apercu['totaux']);
    }

    public function test_une_espace_insecable_autour_du_mail_ne_le_rend_pas_invalide(): void
    {
        $apercu = $this->import->apercu($this->csv(["Dupont;\u{A0}Jean ;;;;;\u{A0}jean.dupont@example.test\u{A0}\u{200B};asso;"]));

        $this->assertSame(0, $apercu['totaux']['erreurs']);
        $this->assertSame('jean.dupont@example.test', $apercu['lignes'][0]->valeur('mail'));
        $this->assertSame('Jean', $apercu['lignes'][0]->valeur('prenom'));
    }

    public function test_un_texte_trop_long_est_signale_des_l_apercu(): void
    {
        $apercu = $this->import->apercu($this->csv([str_repeat('x', 256).';Jean;;;'.str_repeat('9', 300).';;jean.dupont@example.test;asso;']));

        $this->assertSame(1, $apercu['totaux']['erreurs']);
        $this->assertStringContainsString('colonne « nom »', implode(' ', $apercu['lignes'][0]->erreurs));
        $this->assertStringContainsString('colonne « promo »', implode(' ', $apercu['lignes'][0]->erreurs));
    }

    public function test_l_apercu_signale_chaque_probleme(): void
    {
        Pg::factory()->create(['email' => 'deja@ensam.eu']);

        $apercu = $this->import->apercu($this->csv([
            'Dupont;Jean;Machin;92;225;Cl;jean@ensam.eu;asso,mp;Promo 225',
            'Durand;Paul;Truc;93;225;Cl;jean@ensam.eu;asso;',
            'Martin;Léa;Bidule;94;225;Cl;deja@ensam.eu;asso;',
            'Petit;Max;Chose;95;225;Cl;pas-un-mail;asso;',
            'Roux;Ana;Zut;96;225;Cl;ana@ensam.eu;banque;',
            ';Sans;;;;;sans@ensam.eu;;',
        ]));

        $statuts = array_map(fn ($l) => $l->statut(), $apercu['lignes']);
        $this->assertSame(['avertissement', 'erreur', 'erreur', 'erreur', 'erreur', 'erreur'], $statuts);
        $this->assertSame(5, $apercu['totaux']['erreurs']);
        $this->assertStringContainsString('double', $apercu['lignes'][1]->erreurs[0]);
        $this->assertStringContainsString('existe déjà', $apercu['lignes'][2]->erreurs[0]);
        $this->assertStringContainsString('sera créé', $apercu['lignes'][0]->avertissements[0]);
    }

    public function test_tout_ou_rien(): void
    {
        $contenu = $this->csv([
            'Dupont;Jean;Machin;92;225;Cl;jean@ensam.eu;asso;',
            'Durand;Paul;Truc;93;225;Cl;pas-un-mail;asso;',
        ]);

        try {
            $this->import->importer($contenu, 'promo.csv', $this->admin);
            $this->fail('L’import aurait dû être refusé.');
        } catch (RuntimeException) {
        }

        $this->assertFalse(Pg::where('email', 'jean@ensam.eu')->exists());
        $this->assertSame(0, ImportComptes::count());
    }

    public function test_un_import_cree_les_comptes_le_lot_et_envoie_les_identifiants(): void
    {
        $contenu = $this->csv([
            'Dupont;Jean;Machin;92;225;Cl;Jean@ensam.eu;asso,mp;Promo 225',
            'Durand;Paul;Truc;93;225;Cl;paul@ensam.eu;;Promo 225',
        ]);

        $lot = $this->import->importer($contenu, 'promo.csv', $this->admin);

        $jean = Pg::where('email', 'jean@ensam.eu')->firstOrFail();
        $paul = Pg::where('email', 'paul@ensam.eu')->firstOrFail();
        $journal = app(Journal::class);

        $this->assertSame(2, $lot->nombre_comptes);
        $this->assertSame($contenu, $lot->fresh()->contenu_fichier);
        $this->assertSame(0, $journal->solde(Entite::Asso, $jean->id));
        $this->assertSame(0, $journal->solde(Entite::Mp, $jean->id));
        $this->assertSame(0, $journal->solde(Entite::Asso, $paul->id));
        $this->assertNull($journal->solde(Entite::Mp, $paul->id), 'Sans entité précisée : compte Asso seulement.');
        $this->assertSame(['Promo 225'], $jean->groupes->pluck('nom')->all());
        Notification::assertSentTo([$jean, $paul], BienvenueNotification::class);
    }

    public function test_le_meme_fichier_n_est_pas_importe_deux_fois(): void
    {
        $contenu = $this->csv(['Dupont;Jean;Machin;92;225;Cl;jean@ensam.eu;asso;']);
        $this->import->importer($contenu, 'promo.csv', $this->admin);

        $this->assertStringContainsString('déjà été importé', $this->import->apercu($contenu)['erreur_globale']);
    }

    /** Chaque ligne relisait tous les membres du groupe : 4 000 comptes prenaient 48 s et l'import était coupé. */
    public function test_un_gros_import_ne_relit_pas_tout_le_groupe_a_chaque_ligne(): void
    {
        $lignes = array_map(fn (int $i) => "Nom$i;Prenom$i;Buque$i;$i;225;Cl;essai$i@example.test;asso;Promo 225", range(1, 20));

        $lectures = 0;
        DB::listen(function ($requete) use (&$lectures) {
            $lectures += (int) preg_match('/^select .* from .groupe_pg./', $requete->sql);
        });
        $this->import->importer($this->csv($lignes), 'promo.csv', $this->admin);

        $this->assertSame(0, $lectures);
        $this->assertSame(20, Groupe::where('nom', 'Promo 225')->first()->membres()->count());
    }

    public function test_un_import_coupe_en_route_ne_laisse_rien_et_se_recommence(): void
    {
        $csv = $this->csv([
            'Dupont;Jean;Machin;92;225;Cl;jean@ensam.eu;asso,mp;',
            'Durand;Paul;Truc;93;225;Cl;paul@ensam.eu;asso,mp;',
        ]);

        // Panne à l'ouverture du deuxième compte MP (page coupée, base injoignable…).
        $journal = $this->partialMock(Journal::class);
        $journal->shouldReceive('ouvrirCompte')->times(4)->andReturnUsing(function (Entite $entite, int $pgId) {
            static $appels = 0;
            if (++$appels === 4) {
                throw new RuntimeException('panne');
            }
            Solde::de($entite)->create(['pg_id' => $pgId, 'solde_centimes' => 0]);
        });

        try {
            app(ImportDeComptes::class)->importer($csv, 'promo.csv', $this->admin);
            $this->fail('La panne aurait dû remonter.');
        } catch (RuntimeException $e) {
            $this->assertSame('panne', $e->getMessage());
        }

        $this->assertSame(0, Pg::where('email', 'like', '%@ensam.eu')->count());
        $this->assertSame(0, ImportComptes::count());
        $this->assertSame(0, Solde::de(Entite::Mp)->count());

        // Le même fichier passe ensuite sans rien corriger.
        $this->import->importer($csv, 'promo.csv', $this->admin);
        $this->assertSame(2, Solde::de(Entite::Mp)->count());
    }

    public function test_annuler_un_lot(): void
    {
        $lot = $this->import->importer($this->csv([
            'Dupont;Jean;Machin;92;225;Cl;jean@ensam.eu;asso;',
            'Durand;Paul;Truc;93;225;Cl;paul@ensam.eu;asso;',
        ]), 'promo.csv', $this->admin, envoyerIdentifiants: false);

        // Paul a déjà rechargé : son compte a de l'historique, on ne le supprime pas.
        $paul = Pg::where('email', 'paul@ensam.eu')->first();
        app(Journal::class)->enregistrer(new NouvelleEcriture(Entite::Asso, $paul->id, TypeMouvement::RechargeCb, 1000, Canal::Prestataire));

        $resultat = $this->import->annuler($lot, $this->admin);

        $this->assertSame(['supprimes' => 1, 'desactives' => 1], $resultat);
        $this->assertFalse(Pg::where('email', 'jean@ensam.eu')->exists());
        $this->assertSame(EtatCompte::Desactive, $paul->fresh()->etat);
        $this->assertNotNull($lot->fresh()->annule_le);
    }

    public function test_les_comptes_temporaires_sont_desactives_a_expiration(): void
    {
        $this->import->importer($this->csv(['Invité;Gala;;;;;invite@example.test;asso;Gala 2027']), 'gala.csv', $this->admin, now()->addDays(3), false);
        $invite = Pg::where('email', 'invite@example.test')->first();

        $this->artisan('mytbk:desactiver-comptes-expires')->assertSuccessful();
        $this->assertSame(EtatCompte::Actif, $invite->fresh()->etat);

        // Le jour même, l'invité garde son compte pour la soirée ; il ferme la nuit suivante.
        $this->travel(3)->days();
        $this->artisan('mytbk:desactiver-comptes-expires')->assertSuccessful();
        $this->assertSame(EtatCompte::Actif, $invite->fresh()->etat);

        $this->travel(1)->days();
        $this->artisan('mytbk:desactiver-comptes-expires')->assertSuccessful();
        $this->assertSame(EtatCompte::Desactive, $invite->fresh()->etat);
    }

    public function test_un_compte_temporaire_reactive_par_un_admin_n_est_pas_redesactive_la_nuit_suivante(): void
    {
        $comptes = app(GestionComptes::class);
        $pg = Pg::factory()->create(['expire_le' => today()->subDay()]);
        $comptes->desactiverComptesExpires();
        $this->assertSame(EtatCompte::Desactive, $pg->refresh()->etat);

        $comptes->changerEtat($pg, EtatCompte::Actif, 'Il reste une semaine de plus', $this->admin->id);
        $this->assertSame([], $comptes->desactiverComptesExpires());

        $this->assertSame(EtatCompte::Actif, $pg->refresh()->etat);
        $this->assertNull($pg->expire_le);
    }

    public function test_un_gala_de_plus_de_mille_invites_expire_en_une_nuit(): void
    {
        $this->inserer(1100, fn (int $i) => ['email' => "invite$i@example.test", 'expire_le' => now()->subDay()]);

        $this->artisan('mytbk:desactiver-comptes-expires')->assertSuccessful();

        $this->assertSame(1100, Pg::where('etat', EtatCompte::Desactive->value)->count());
    }

    public function test_plus_de_mille_sans_alcool_se_levent_ensemble(): void
    {
        $this->inserer(1100, fn (int $i) => ['email' => "sobre$i@example.test", 'avec_alcool' => false, 'sans_alcool_jusqu_au' => now()->subMinute()]);

        $this->artisan('mytbk:lever-sans-alcool-termines')->assertSuccessful();

        $this->assertSame(0, Pg::where('avec_alcool', false)->count());
    }

    /** Beaucoup de comptes d'un coup, sans passer par la fabrique (trop lente). */
    private function inserer(int $combien, callable $champs): void
    {
        foreach (array_chunk(range(1, $combien), 100) as $lot) {
            Pg::insert(array_map(fn (int $i) => $champs($i) + ['nom' => "Nom$i", 'prenom' => 'Test', 'etat' => EtatCompte::Actif->value], $lot));
        }
    }
}
