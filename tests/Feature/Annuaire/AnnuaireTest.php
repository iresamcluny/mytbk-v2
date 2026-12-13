<?php

namespace Tests\Feature\Annuaire;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Annuaire\Repertoire;
use App\Domaines\Annuaire\Telephone;
use App\Domaines\Droits\Role;
use App\Domaines\Rgpd\DonneesPersonnelles;
use App\Domaines\Rgpd\ExportDonnees;
use App\Livewire\Annuaire\Annuaire;
use App\Livewire\Mytbk\MonCompte;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AnnuaireTest extends TestCase
{
    use RefreshDatabase;

    /** Un rôle sans aucun droit, avec deux grades. */
    private function roleSansDroit(): Role
    {
        $role = Role::factory()->create(['nom' => 'Fanfare', 'permissions_autorisees' => []]);
        $chef = $role->niveaux()->create(['nom' => 'chef²', 'rang' => 1, 'est_chef' => true, 'permissions' => []]);
        $membre = $role->niveaux()->create(['nom' => 'boulss', 'rang' => 2, 'est_chef' => false, 'permissions' => []]);

        $vieux = Pg::factory()->create(['prenom' => 'Ancien', 'nom' => 'Dupont', 'promo' => '223', 'telephone' => '06 11 22 33 44']);
        $jeune = Pg::factory()->create(['prenom' => 'Jeune', 'nom' => 'Martin', 'promo' => '225', 'telephone' => '06 55 66 77 88', 'telephone_masque' => true]);
        $role->membres()->create(['pg_id' => $vieux->id, 'niveau_id' => $membre->id]);
        $role->membres()->create(['pg_id' => $jeune->id, 'niveau_id' => $chef->id]);

        return $role;
    }

    public function test_un_role_sans_droit_apparait_avec_ses_membres_classes_par_grade_puis_prom(): void
    {
        $this->roleSansDroit();
        $voit = Pg::factory()->create();

        $roles = app(Repertoire::class)->roles('Fanf', Repertoire::PAR_GRADE);
        $this->assertSame(['Martin', 'Dupont'], $roles->first()->membres->pluck('pg.nom')->all());

        $roles = app(Repertoire::class)->roles('Fanf', Repertoire::PAR_PROMO);
        $this->assertSame(['Martin', 'Dupont'], $roles->first()->membres->pluck('pg.nom')->all());

        // Une seule barre de recherche, sans choix de tri à comprendre.
        $this->actingAs($voit)->get(route('annuaire'))->assertOk()->assertSee('Fanfare')->assertDontSee('Par grade');
    }

    public function test_le_tri_par_prom_met_la_plus_recente_d_abord_meme_contre_le_grade(): void
    {
        $role = Role::factory()->create(['nom' => 'Club']);
        $haut = $role->niveaux()->create(['nom' => 'chef²', 'rang' => 1, 'est_chef' => true, 'permissions' => []]);
        $bas = $role->niveaux()->create(['nom' => 'membre', 'rang' => 2, 'est_chef' => false, 'permissions' => []]);
        $a = Pg::factory()->create(['nom' => 'Aaa', 'promo' => '223']);
        $b = Pg::factory()->create(['nom' => 'Bbb', 'promo' => '225']);
        $role->membres()->create(['pg_id' => $a->id, 'niveau_id' => $haut->id]);
        $role->membres()->create(['pg_id' => $b->id, 'niveau_id' => $bas->id]);

        $this->assertSame(['Aaa', 'Bbb'], app(Repertoire::class)->roles('Club', Repertoire::PAR_GRADE)->first()->membres->pluck('pg.nom')->all());
        $this->assertSame(['Bbb', 'Aaa'], app(Repertoire::class)->roles('Club', Repertoire::PAR_PROMO)->first()->membres->pluck('pg.nom')->all());
    }

    public function test_le_telephone_masque_n_apparait_pas_mais_les_autres_oui(): void
    {
        $this->roleSansDroit();

        Livewire::actingAs(Pg::factory()->create())
            ->test(Annuaire::class)
            ->assertSee('06 11 22 33 44')
            ->assertDontSee('06 55 66 77 88');
    }

    public function test_la_recherche_trouve_une_personne_et_ses_roles(): void
    {
        $this->roleSansDroit();

        Livewire::actingAs(Pg::factory()->create())
            ->test(Annuaire::class)
            ->set('recherche', 'Dupont')
            ->assertSeeInOrder(['Personnes', 'Ancien Dupont', 'Fanfare (boulss)']);
    }

    public function test_l_annuaire_demande_d_etre_connecte(): void
    {
        $this->get(route('annuaire'))->assertRedirect(route('login'));
    }

    public function test_un_pg_anonymise_n_apparait_plus(): void
    {
        $role = $this->roleSansDroit();
        $pg = Pg::factory()->create(['telephone' => '06 99 99 99 99']);
        $niveau = $role->niveaux()->first();
        $pg->forceFill(['anonymise_le' => now()])->save();
        $role->membres()->create(['pg_id' => $pg->id, 'niveau_id' => $niveau->id]);

        $this->assertCount(2, app(Repertoire::class)->roles('Fanfare')->first()->membres);
        $this->assertNull(app(Telephone::class)->visible($pg));
    }

    public function test_le_pg_enregistre_masque_et_efface_son_numero(): void
    {
        $pg = Pg::factory()->create();

        Livewire::actingAs($pg)->test(MonCompte::class)
            ->set('telephone', '+33 6 12 34 56 78')
            ->set('telephoneMasque', true)
            ->call('enregistrerTelephone')
            ->assertSet('erreurTelephone', null);

        $pg->refresh();
        $this->assertSame('+33 6 12 34 56 78', $pg->telephone);
        $this->assertTrue($pg->telephone_masque);
        $this->assertNull(app(Telephone::class)->visible($pg));
        // Le numéro lui-même n'est jamais dans l'historique.
        $this->assertDatabaseHas('historique', ['action' => 'annuaire.telephone_modifie', 'details' => null]);

        Livewire::actingAs($pg)->test(MonCompte::class)->call('effacerTelephone');
        $pg->refresh();
        $this->assertNull($pg->telephone);
        $this->assertFalse($pg->telephone_masque);
    }

    public function test_un_numero_invalide_est_refuse(): void
    {
        $pg = Pg::factory()->create();

        Livewire::actingAs($pg)->test(MonCompte::class)
            ->set('telephone', 'pas un numéro')
            ->call('enregistrerTelephone')
            ->assertSee('Ce numéro n’est pas valide');

        $this->assertNull($pg->fresh()->telephone);
    }

    public function test_le_telephone_est_dans_l_export_et_efface_a_l_anonymisation(): void
    {
        $pg = Pg::factory()->create(['telephone' => '06 12 34 56 78', 'telephone_masque' => true]);
        $donnees = app(ExportDonnees::class)->pour($pg);
        $this->assertSame('06 12 34 56 78', $donnees['compte']['telephone']);
        $this->assertTrue($donnees['compte']['telephone_masque_dans_l_annuaire']);

        app(DonneesPersonnelles::class)->anonymiser($pg, $this->adminIresam()->id);
        $pg->refresh();
        $this->assertNull($pg->telephone);
        $this->assertFalse($pg->telephone_masque);
    }
}
