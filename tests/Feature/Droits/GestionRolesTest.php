<?php

namespace Tests\Feature\Droits;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Droits\DroitRefuse;
use App\Domaines\Droits\GestionRoles;
use App\Domaines\Droits\Permission as P;
use App\Domaines\Droits\Role;
use App\Domaines\Historique\Historique;
use App\Domaines\Pians\Pians;
use App\Livewire\Droits\GestionRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Rôles, niveaux et garde-fous du chef² (§ 2.1 bis, validés le 02/12/2026).
 */
class GestionRolesTest extends TestCase
{
    use RefreshDatabase;

    private GestionRoles $roles;

    private Pg $admin;

    private Pg $chef;

    private Role $bb;

    protected function setUp(): void
    {
        parent::setUp();
        $this->roles = app(GestionRoles::class);
        $this->admin = $this->adminIresam();
        $this->chef = Pg::factory()->create();

        // Le bb : l'I-Resam autorise ces permissions, et le chef² les a toutes.
        $this->bb = $this->roles->creerRole(
            $this->admin, 'bb', [P::Buquer, P::AnnulerHorsDelai, P::GererProduits, P::VoirStats], $this->chef, Pians::factory()->create(['nom' => 'bb']),
        );
    }

    public function test_un_role_cree_a_un_niveau_chef_et_son_premier_chef(): void
    {
        $this->assertSame(1, $this->bb->nombreDeChefs());
        $this->assertTrue($this->roles->estChef($this->chef, $this->bb));
        $this->assertTrue($this->chef->aLaPermission(P::Buquer));
    }

    public function test_seul_un_admin_iresam_cree_un_role(): void
    {
        $this->expectException(DroitRefuse::class);
        $this->roles->creerRole($this->chef, 'foys', [P::Buquer], $this->chef);
    }

    public function test_le_chef_gere_les_membres_et_les_niveaux_de_son_role(): void
    {
        $motivss = $this->roles->creerNiveau($this->chef, $this->bb, "motiv'ss", [P::Buquer]);
        $serveur = Pg::factory()->create();

        $this->roles->ajouterMembre($this->chef, $this->bb, $serveur, $motivss);

        $this->assertTrue($serveur->aLaPermission(P::Buquer, $this->bb->pians));
        $this->assertFalse($serveur->aLaPermission(P::AnnulerHorsDelai));
    }

    public function test_on_ajoute_plusieurs_pg_d_un_coup_et_toute_une_promo(): void
    {
        $motivss = $this->roles->creerNiveau($this->chef, $this->bb, "motiv'ss", [P::Buquer]);
        $deja = Pg::factory()->create(['promo' => '925']);
        $this->roles->ajouterMembre($this->chef, $this->bb, $deja, $motivss);
        Pg::factory()->count(2)->create(['promo' => '925']);
        Pg::factory()->create(['promo' => '924']);
        Pg::factory()->create(['promo' => '925', 'etat' => EtatCompte::Desactive]);

        $this->assertSame(['925', '924'], array_slice($this->roles->promosDisponibles(), 0, 2));
        $promo = $this->roles->pgsDeLaPromo('925');
        $this->assertCount(3, $promo);

        $compte = $this->roles->ajouterMembres($this->chef, $this->bb, $promo, $motivss);
        $this->assertSame(1, $compte['deja']);
        $this->assertSame(2, $compte['ajoutes']);
        $this->assertDatabaseHas('historique', ['action' => 'role.membres_ajoutes']);

        // Un autre lot : les inactifs sont passés.
        $inactif = Pg::factory()->create(['etat' => EtatCompte::Desactive]);
        $this->assertSame(1, $this->roles->ajouterMembres($this->chef, $this->bb, [$inactif], $motivss)['inactifs']);
        $this->assertFalse($inactif->aLaPermission(P::Buquer, $this->bb->pians));

        // Il faut avoir le droit de gérer le rôle.
        $this->expectException(DroitRefuse::class);
        $this->roles->ajouterMembres($deja, $this->bb, [Pg::factory()->create()], $motivss);
    }

    public function test_l_ecran_ajoute_une_selection_de_pg_et_une_promo(): void
    {
        $motivss = $this->roles->creerNiveau($this->chef, $this->bb, "motiv'ss", [P::Buquer]);
        $a = Pg::factory()->create(['promo' => '300']);
        $b = Pg::factory()->create(['promo' => '300']);
        $c = Pg::factory()->create(['promo' => '301']);

        Livewire::actingAs($this->chef)->test(GestionRole::class, ['role' => $this->bb])
            // Sur téléphone, les membres s'affichent en cartes : « Retirer » ne sort plus de l'écran.
            ->assertSeeHtml('data-cartes')
            ->assertSeeHtml('data-label="Niveau"')
            ->call('ajouterALaSelection', $c->id)
            ->set('promoLot', '300')
            ->call('ajouterLaPromoALaSelection')
            ->assertCount('selectionLot', 3)
            ->call('retirerDeLaSelection', $c->id)
            ->set('niveauPourLot', (string) $motivss->id)
            ->call('ajouterLaSelection')
            ->assertSet('selectionLot', []);

        $this->assertTrue($a->aLaPermission(P::Buquer, $this->bb->pians));
        $this->assertTrue($b->aLaPermission(P::Buquer, $this->bb->pians));
        $this->assertFalse($c->aLaPermission(P::Buquer, $this->bb->pians));
    }

    public function test_une_permission_ne_vaut_que_pour_le_bar_du_role(): void
    {
        $motivss = $this->roles->creerNiveau($this->chef, $this->bb, "motiv'ss", [P::Buquer]);
        $serveur = Pg::factory()->create();
        $this->roles->ajouterMembre($this->chef, $this->bb, $serveur, $motivss);

        $foys = Pians::factory()->create(['nom' => "foy's"]);

        $this->assertFalse($serveur->aLaPermission(P::Buquer, $foys));
    }

    public function test_un_chef_ne_donne_pas_une_permission_qu_il_n_a_pas(): void
    {
        // L'admin retire « voir les stats » au niveau du chef², mais la laisse autorisée pour le rôle.
        $niveauChef = $this->bb->niveaux()->where('est_chef', true)->first();
        $this->roles->modifierNiveau($this->admin, $niveauChef, 'chef²', [P::Buquer, P::AnnulerHorsDelai, P::GererProduits]);

        $this->expectException(DroitRefuse::class);
        $this->roles->creerNiveau($this->chef, $this->bb, 'stats', [P::VoirStats]);
    }

    public function test_un_chef_ne_donne_pas_une_permission_non_autorisee_pour_le_role(): void
    {
        $this->expectException(DroitRefuse::class);
        $this->roles->creerNiveau($this->chef, $this->bb, 'stock', [P::GererStock]);
    }

    public function test_certaines_permissions_ne_se_deleguent_jamais(): void
    {
        $tresorerie = $this->roles->creerRole($this->admin, 'Trésorier Asso', [P::Tresorerie, P::Buquer], $this->chef);

        $this->expectException(DroitRefuse::class);
        $this->roles->creerNiveau($this->chef, $tresorerie, 'adjoint', [P::Tresorerie]);
    }

    public function test_l_admin_peut_donner_une_permission_non_delegable(): void
    {
        $tresorerie = $this->roles->creerRole($this->admin, 'Trésorier Asso', [P::Tresorerie], $this->chef);
        $adjoint = $this->roles->creerNiveau($this->admin, $tresorerie, 'adjoint', [P::Tresorerie]);

        $this->assertSame(['tresorerie'], $adjoint->permissions);
    }

    public function test_un_role_garde_toujours_au_moins_un_chef(): void
    {
        $this->expectException(DroitRefuse::class);
        $this->roles->retirerMembre($this->chef, $this->bb, $this->chef);
    }

    public function test_le_dernier_chef_ne_peut_pas_se_retrograder(): void
    {
        $motivss = $this->roles->creerNiveau($this->chef, $this->bb, "motiv'ss", [P::Buquer]);

        $this->expectException(DroitRefuse::class);
        $this->roles->changerNiveau($this->chef, $this->bb, $this->chef, $motivss);
    }

    public function test_passer_la_main(): void
    {
        $motivss = $this->roles->creerNiveau($this->chef, $this->bb, "motiv'ss", [P::Buquer]);
        $successeur = Pg::factory()->create();

        $this->roles->passerLaMain($this->chef, $this->bb, $successeur, $motivss);

        $this->assertTrue($this->roles->estChef($successeur, $this->bb));
        $this->assertFalse($this->roles->estChef($this->chef, $this->bb));
        $this->assertTrue($this->chef->aLaPermission(P::Buquer));
        $this->assertSame(1, $this->bb->nombreDeChefs());
    }

    public function test_passer_la_main_et_quitter_le_role(): void
    {
        $successeur = Pg::factory()->create();

        $this->roles->passerLaMain($this->chef, $this->bb, $successeur);

        $this->assertFalse($this->bb->membres()->where('pg_id', $this->chef->id)->exists());
        $this->assertTrue($this->roles->estChef($successeur, $this->bb));
    }

    public function test_passer_la_main_ne_sert_pas_a_nommer_un_deuxieme_chef(): void
    {
        // Le rôle du trésorier : son chef² a une permission qui ne se délègue jamais.
        $tresorier = Pg::factory()->create();
        $role = $this->roles->creerRole($this->admin, 'Trésorier', [P::Tresorerie, P::BuquageLibre], $tresorier);
        $niveauChef = $role->niveaux()->where('est_chef', true)->firstOrFail();
        $complice = Pg::factory()->create();

        try {
            // « Ensuite, moi : je reste chef² » ferait deux trésoriers sans passer par l'admin.
            $this->roles->passerLaMain($tresorier, $role, $complice, $niveauChef);
            $this->fail('La passation aurait dû être refusée.');
        } catch (DroitRefuse $e) {
            $this->assertStringContainsString('quitter le niveau chef²', $e->getMessage());
        }

        $this->assertFalse($complice->aLaPermission(P::Tresorerie));
        $this->assertSame(1, $role->nombreDeChefs());

        // L'écran refuse aussi une valeur glissée à la main dans la liste « Ensuite, moi ».
        Livewire::actingAs($tresorier)->test(GestionRole::class, ['role' => $role])
            ->set('successeurChoisi', $complice->id)
            ->set('niveauPourAncien', (string) $niveauChef->id)
            ->call('passerLaMain');
        $this->assertFalse($complice->fresh()->aLaPermission(P::Tresorerie));
    }

    public function test_on_ne_passe_pas_la_main_a_un_compte_ferme(): void
    {
        $ferme = Pg::factory()->create(['etat' => EtatCompte::Desactive]);

        $this->expectException(DroitRefuse::class);
        $this->roles->passerLaMain($this->chef, $this->bb, $ferme);
    }

    public function test_l_iresam_peut_retirer_la_gestion_deleguee(): void
    {
        $this->roles->definirGestionDeleguee($this->admin, $this->bb, false);

        $this->assertFalse($this->roles->peutGerer($this->chef, $this->bb->fresh()));
        $this->expectException(DroitRefuse::class);
        $this->roles->creerNiveau($this->chef, $this->bb->fresh(), "motiv'ss", [P::Buquer]);
    }

    public function test_un_simple_membre_ne_gere_pas_le_role(): void
    {
        $motivss = $this->roles->creerNiveau($this->chef, $this->bb, "motiv'ss", [P::Buquer]);
        $serveur = Pg::factory()->create();
        $this->roles->ajouterMembre($this->chef, $this->bb, $serveur, $motivss);

        $this->expectException(DroitRefuse::class);
        $this->roles->ajouterMembre($serveur, $this->bb, Pg::factory()->create(), $motivss);
    }

    public function test_retirer_une_permission_autorisee_la_retire_des_niveaux(): void
    {
        $this->roles->changerPermissionsAutorisees($this->admin, $this->bb, [P::Buquer]);

        $this->assertSame(['buquer'], $this->bb->niveaux()->first()->permissions);
        $this->assertFalse($this->chef->aLaPermission(P::VoirStats));
    }

    public function test_autoriser_une_permission_la_donne_aux_chefs_quand_la_gestion_est_deleguee(): void
    {
        $this->roles->changerPermissionsAutorisees($this->admin, $this->bb, [P::Buquer, P::VoirStats, P::GererProduits, P::AnnulerHorsDelai, P::GererStock]);

        $this->assertContains('gerer_stock', $this->bb->niveaux()->where('est_chef', true)->first()->permissions);

        // Le chef² peut donc la redonner à un niveau.
        $niveau = $this->roles->creerNiveau($this->chef, $this->bb->fresh(), 'stockeur', [P::GererStock]);
        $this->assertSame(['gerer_stock'], $niveau->permissions);
    }

    public function test_un_niveau_donne_par_l_admin_donne_aussi_ces_droits_aux_chefs_en_gestion_deleguee(): void
    {
        $this->roles->changerPermissionsAutorisees($this->admin, $this->bb, [P::Buquer, P::VoirStats, P::GererProduits, P::AnnulerHorsDelai, P::GererStock]);
        $chef = $this->bb->niveaux()->where('est_chef', true)->first();
        $chef->update(['permissions' => ['buquer']]);

        $niveau = $this->roles->creerNiveau($this->admin, $this->bb->fresh(), 'stockeur', [P::GererStock, P::VoirStats]);
        $this->assertEqualsCanonicalizing(['buquer', 'gerer_stock', 'voir_stats'], $chef->fresh()->permissions);

        $this->roles->modifierNiveau($this->admin, $niveau, 'stockeur', [P::GererStock, P::AnnulerHorsDelai]);
        $this->assertContains('annuler_hors_delai', $chef->fresh()->permissions);

        // Le chef² peut les redonner sans erreur.
        $this->roles->modifierNiveau($this->chef, $niveau, 'stockeur', [P::GererStock, P::AnnulerHorsDelai]);
    }

    public function test_un_niveau_donne_par_l_admin_ne_donne_rien_aux_chefs_sans_gestion_deleguee(): void
    {
        $this->roles->definirGestionDeleguee($this->admin, $this->bb, false);
        $chef = $this->bb->niveaux()->where('est_chef', true)->first();
        $chef->update(['permissions' => ['buquer']]);

        $this->roles->creerNiveau($this->admin, $this->bb->fresh(), 'stat', [P::VoirStats]);

        $this->assertSame(['buquer'], $chef->fresh()->permissions);
    }

    public function test_sans_gestion_deleguee_les_chefs_ne_recoivent_pas_les_nouvelles_permissions(): void
    {
        $this->roles->definirGestionDeleguee($this->admin, $this->bb, false);
        $this->roles->changerPermissionsAutorisees($this->admin, $this->bb->fresh(), [P::Buquer, P::VoirStats, P::GererProduits, P::AnnulerHorsDelai, P::GererStock]);

        $this->assertNotContains('gerer_stock', $this->bb->niveaux()->where('est_chef', true)->first()->permissions);
    }

    public function test_chaque_permission_a_sa_section_et_les_sections_sont_dans_l_ordre(): void
    {
        foreach (P::cases() as $p) {
            $this->assertContains($p->section(), P::sections(), $p->value.' : section absente de Permission::sections().');
        }

        $rangees = P::parSections([P::VoirStats, P::Buquer, P::GererRoles, P::GererStock]);

        $this->assertSame(['Caisse et service', 'Consos et stock', 'Administration'], array_keys($rangees));
        $this->assertSame([P::VoirStats, P::GererStock], $rangees['Consos et stock'], 'L’ordre donné est gardé dans la section.');
    }

    public function test_les_permissions_d_un_niveau_sont_rangees_par_section_avec_compteur(): void
    {
        // Le chef² ne voit que les sections des permissions autorisées pour le rôle.
        Livewire::actingAs($this->chef)->test(GestionRole::class, ['role' => $this->bb])
            ->assertSee('data-test="permissions-par-section"', false)
            ->assertSee('Caisse et service')
            ->assertSee('Consos et stock')
            ->assertSee('data-test="tout-permissionsNiveau-caisse-et-service"', false)
            ->assertSee('nbCoches(', false)
            ->assertDontSee('Administration');
    }

    public function test_l_admin_voit_toutes_les_sections_dans_les_permissions_autorisees(): void
    {
        $ecran = Livewire::actingAs($this->admin)->test(GestionRole::class, ['role' => $this->bb]);

        foreach (P::sections() as $section) {
            $ecran->assertSee($section);
        }
        // Les sections de cette liste sont repliées au départ.
        $ecran->assertSee('data-repli="permissionsAutorisees-administration"', false)
            ->assertSee('Gérer les rôles des autres 🔒');
    }

    public function test_chaque_changement_est_journalise(): void
    {
        $motivss = $this->roles->creerNiveau($this->chef, $this->bb, "motiv'ss", [P::Buquer]);
        $this->roles->ajouterMembre($this->chef, $this->bb, Pg::factory()->create(), $motivss);

        $actions = Historique::de($this->bb)->pluck('action')->all();

        $this->assertContains('role.cree', $actions);
        $this->assertContains('role.niveau_cree', $actions);
        $this->assertContains('role.membre_ajoute', $actions);
        $this->assertSame($this->chef->id, Historique::de($this->bb)->where('action', 'role.membre_ajoute')->first()->auteur_pg_id);
    }
}
