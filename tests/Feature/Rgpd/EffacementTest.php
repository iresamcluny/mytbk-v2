<?php

namespace Tests\Feature\Rgpd;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Groupe;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Droits\Permission;
use App\Domaines\Rgpd\DemandeEffacement;
use App\Domaines\Rgpd\DonneesPersonnelles;
use App\Domaines\Rgpd\EffacementRefuse;
use App\Livewire\Annuaire\FichePg;
use App\Livewire\Rgpd\DemandesEffacement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Droit à l'effacement : demande du PG, puis anonymisation par un admin (§ 2.7).
 * On ne supprime jamais un compte qui a de l'historique : on efface l'identité.
 */
class EffacementTest extends TestCase
{
    use RefreshDatabase;

    private int $numero = 0;

    private function pgAvecHistorique(): Pg
    {
        $this->numero++;
        $pg = Pg::factory()->create([
            'prenom' => 'Alice', 'nom' => 'Martin', 'buque' => 'Chacal', 'fams' => '92',
            'email' => "alice{$this->numero}@example.test", 'etat' => EtatCompte::Desactive,
        ]);
        $journal = app(Journal::class);
        $journal->ouvrirCompte(Entite::Asso, $pg->id);
        $journal->enregistrer(new NouvelleEcriture(Entite::Asso, $pg->id, TypeMouvement::RechargeCb, 1000, Canal::Prestataire));
        $journal->enregistrer(new NouvelleEcriture(Entite::Asso, $pg->id, TypeMouvement::Remboursement, -1000, Canal::Tresorerie));

        return $pg;
    }

    public function test_le_pg_demande_puis_retire_sa_demande(): void
    {
        $pg = Pg::factory()->create();
        $donnees = app(DonneesPersonnelles::class);

        $donnees->demanderEffacement($pg);
        $donnees->demanderEffacement($pg);
        $this->assertSame(1, DemandeEffacement::query()->enAttente()->where('pg_id', $pg->id)->count());

        $donnees->retirerDemande($pg);
        $this->assertNull($donnees->demandeEnAttente($pg));
        $this->assertDatabaseHas('historique', ['action' => 'rgpd.effacement_demande']);
        $this->assertDatabaseHas('historique', ['action' => 'rgpd.effacement_retire']);
    }

    public function test_anonymiser_efface_l_identite_et_garde_les_mouvements(): void
    {
        $pg = $this->pgAvecHistorique();
        $admin = $this->adminIresam();
        Groupe::create(['nom' => 'Prom 225', 'type' => 'promo'])->membres()->attach($pg->id);
        DB::table('sessions')->insert(['id' => 's1', 'user_id' => $pg->id, 'payload' => '', 'last_activity' => time()]);
        DB::table('password_reset_tokens')->insert(['email' => $pg->email, 'token' => 'x', 'created_at' => now()]);
        DB::table('historique')->insert(['auteur_pg_id' => $pg->id, 'action' => 'test', 'ip' => '203.0.113.7', 'created_at' => now()]);
        $demande = app(DonneesPersonnelles::class)->demanderEffacement($pg);

        app(DonneesPersonnelles::class)->anonymiser($pg, $admin->id);

        $pg->refresh();
        foreach (['prenom', 'nom', 'buque', 'fams', 'promo', 'tbk', 'email', 'password', 'pin_hmac'] as $champ) {
            $this->assertNull($pg->{$champ}, $champ);
        }
        $this->assertNotNull($pg->anonymise_le);
        $this->assertSame(EtatCompte::Archive, $pg->etat);
        $this->assertSame('Compte anonymisé n° '.$pg->id, $pg->nomAffiche());
        $this->assertSame(0, $pg->groupes()->count());
        $this->assertSame(0, DB::table('sessions')->where('user_id', $pg->id)->count());
        $this->assertSame(0, DB::table('password_reset_tokens')->count());
        $this->assertNull(DB::table('historique')->where('action', 'test')->value('ip'));

        // La comptabilité ne bouge pas.
        $this->assertSame(2, Mouvement::de(Entite::Asso)->where('pg_id', $pg->id)->count());
        $this->assertSame(0, app(Journal::class)->solde(Entite::Asso, $pg->id));
        $this->assertSame([], app(Journal::class)->ecarts(Entite::Asso));

        $demande->refresh();
        $this->assertSame('anonymise', $demande->decision);
        $this->assertSame($admin->id, $demande->traitee_par_pg_id);
    }

    /**
     * Garde-fou : si quelqu'un ajoute une colonne à `pg` (une donnée sur la
     * personne), ce test échoue tant qu'elle n'est pas effacée par
     * DonneesPersonnelles::anonymiser, ou déclarée ici comme sans lien avec
     * la personne. Penser aussi à ExportDonnees et à docs/rgpd.md.
     */
    public function test_toutes_les_colonnes_de_pg_sont_traitees_par_l_anonymisation(): void
    {
        $pg = $this->pgAvecHistorique();
        $pg->forceFill(['expire_le' => today(), 'motif_etat' => 'x', 'zk_asso' => true, 'motif_zk_asso' => 'x', 'zk_mp' => true, 'motif_zk_mp' => 'x', 'ancien_id' => 42, 'pin_hmac' => str_repeat('a', 64), 'pin_genere_le' => now(), 'derniere_connexion_le' => now(), 'remember_token' => 'abc', 'sans_alcool_jusqu_au' => now()->addDays(5), 'telephone' => '06 12 34 56 78', 'poids_kg' => 70, 'sexe' => 'h', 'profil_alcool_modifie_le' => now(), 'personne_confiance_id' => Pg::factory()->create()->id, 'sans_alcool_impose_par_id' => Pg::factory()->create()->id])->save();

        app(DonneesPersonnelles::class)->anonymiser($pg, $this->adminIresam()->id);

        // Colonnes qui ne disent rien sur la personne : numéro, état, droit à l'alcool, dates techniques.
        $sansLienAvecLaPersonne = ['id', 'etat', 'zk_asso', 'zk_mp', 'avec_alcool', 'caisse_comme_d_habitude', 'caisse_en_ce_moment', 'telephone_masque', 'notifications_mail', 'notifications_buquage', 'anonymise_le', 'created_at', 'updated_at', 'import_id'];
        $ligne = (array) DB::table('pg')->where('id', $pg->id)->first();

        foreach (array_diff(array_keys($ligne), $sansLienAvecLaPersonne) as $colonne) {
            $this->assertNull($ligne[$colonne], "La colonne pg.$colonne n'est pas effacée par l'anonymisation.");
        }
    }

    public function test_l_historique_ne_garde_aucun_nom_apres_l_effacement(): void
    {
        $pg = $this->pgAvecHistorique();
        app(DonneesPersonnelles::class)->anonymiser($pg, $this->adminIresam()->id);

        $lignes = json_encode(DB::table('historique')->get());

        $this->assertStringNotContainsString('alice', strtolower($lignes));
        $this->assertDatabaseHas('historique', ['action' => 'rgpd.compte_anonymise', 'sujet_id' => $pg->id]);
    }

    public function test_un_solde_non_nul_empeche_l_anonymisation(): void
    {
        $pg = $this->pgAvecHistorique();
        app(Journal::class)->enregistrer(new NouvelleEcriture(Entite::Asso, $pg->id, TypeMouvement::RechargeCb, 250, Canal::Prestataire));

        $this->assertStringContainsString('(2,50 €)', app(DonneesPersonnelles::class)->empechement($pg));
        $this->expectException(EffacementRefuse::class);
        app(DonneesPersonnelles::class)->anonymiser($pg, $this->adminIresam()->id);
    }

    public function test_un_pg_encore_dans_un_role_ne_s_anonymise_pas(): void
    {
        $pg = $this->pgAvecHistorique();
        $this->donnerRole($pg, [Permission::Buquer]);

        $this->assertStringContainsString('rôle', app(DonneesPersonnelles::class)->empechement($pg));
        $this->expectException(EffacementRefuse::class);
        app(DonneesPersonnelles::class)->anonymiser($pg, $this->adminIresam()->id);

        $this->assertNotNull($pg->fresh()->email);
    }

    public function test_un_compte_deja_anonymise_ne_l_est_pas_deux_fois(): void
    {
        $pg = $this->pgAvecHistorique();
        $admin = $this->adminIresam();
        app(DonneesPersonnelles::class)->anonymiser($pg, $admin->id);

        $this->expectException(EffacementRefuse::class);
        app(DonneesPersonnelles::class)->anonymiser($pg->fresh(), $admin->id);
    }

    public function test_le_refus_est_motive_et_montre_au_pg(): void
    {
        $pg = Pg::factory()->create();
        $admin = $this->adminIresam();
        $demande = app(DonneesPersonnelles::class)->demanderEffacement($pg);

        app(DonneesPersonnelles::class)->refuserDemande($demande, 'Ton solde Asso est de 2,50 €.', $admin->id);

        $this->assertNull(app(DonneesPersonnelles::class)->demandeEnAttente($pg));
        $this->actingAs($pg)->get('/settings/donnees')->assertSee('Ton solde Asso est de 2,50 €.');
    }

    public function test_anonymiser_un_groupe_laisse_les_comptes_actifs_ou_avec_solde(): void
    {
        $admin = $this->adminIresam();
        $parti = $this->pgAvecHistorique();
        $actif = Pg::factory()->create();
        $avecSolde = $this->pgAvecHistorique();
        app(Journal::class)->enregistrer(new NouvelleEcriture(Entite::Asso, $avecSolde->id, TypeMouvement::RechargeCb, 100, Canal::Prestataire));
        $groupe = Groupe::create(['nom' => 'Prom 220', 'type' => 'promo']);
        $groupe->membres()->attach([$parti->id, $actif->id, $avecSolde->id]);

        $resultat = app(DonneesPersonnelles::class)->anonymiserGroupe($groupe, $admin->id);

        $this->assertSame(['anonymises' => 1, 'laisses' => 2], $resultat);
        $this->assertNotNull($parti->fresh()->anonymise_le);
        $this->assertNull($actif->fresh()->anonymise_le);
        $this->assertNull($avecSolde->fresh()->anonymise_le);
    }

    public function test_depuis_la_fiche_il_faut_retaper_le_numero_du_compte(): void
    {
        $pg = $this->pgAvecHistorique();
        $admin = $this->adminIresam();

        Livewire::actingAs($admin)->test(FichePg::class, ['pg' => $pg])
            ->set('confirmationEffacement', '999999')
            ->call('anonymiser')
            ->assertSet('erreurEffacement', 'Tape le numéro du compte pour confirmer.');
        $this->assertNull($pg->fresh()->anonymise_le);

        Livewire::actingAs($admin)->test(FichePg::class, ['pg' => $pg])
            ->set('confirmationEffacement', (string) $pg->id)
            ->call('anonymiser')
            ->assertSet('erreurEffacement', null);
        $this->assertNotNull($pg->fresh()->anonymise_le);
    }

    public function test_seul_un_admin_des_comptes_anonymise_depuis_la_fiche(): void
    {
        $pg = $this->pgAvecHistorique();

        Livewire::actingAs(Pg::factory()->create())->test(FichePg::class, ['pg' => $pg])
            ->set('confirmationEffacement', (string) $pg->id)
            ->call('anonymiser')
            ->assertForbidden();
        $this->assertNull($pg->fresh()->anonymise_le);
    }

    public function test_l_ecran_des_demandes_liste_anonymise_et_refuse(): void
    {
        $admin = $this->adminIresam();
        $partant = $this->pgAvecHistorique();
        $debiteur = $this->pgAvecHistorique();
        app(Journal::class)->enregistrer(new NouvelleEcriture(Entite::Asso, $debiteur->id, TypeMouvement::RechargeCb, 100, Canal::Prestataire));
        $donnees = app(DonneesPersonnelles::class);
        $demandePartant = $donnees->demanderEffacement($partant);
        $demandeDebiteur = $donnees->demanderEffacement($debiteur);

        $this->actingAs($admin)->get('/admin/demandes-effacement')->assertOk()->assertSee('Pas encore possible');

        Livewire::actingAs($admin)->test(DemandesEffacement::class)
            ->call('anonymiser', $demandePartant->id)
            ->call('anonymiser', $demandeDebiteur->id)
            ->assertSee('solde')
            ->call('refuser', $demandeDebiteur->id)
            ->assertSee('Écris la raison')
            ->set('reponses.'.$demandeDebiteur->id, 'Solde à régler')
            ->call('refuser', $demandeDebiteur->id)
            ->assertSee('Aucune demande en attente');

        $this->assertNotNull($partant->fresh()->anonymise_le);
        $this->assertNull($debiteur->fresh()->anonymise_le);
        $this->assertSame('Solde à régler', $demandeDebiteur->fresh()->reponse);
    }

    public function test_les_demandes_sont_reservees_aux_admins_des_comptes(): void
    {
        $this->actingAs(Pg::factory()->create())->get('/admin/demandes-effacement')->assertForbidden();
    }
}
