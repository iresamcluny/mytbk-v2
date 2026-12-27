<?php

namespace Tests\Feature\Migration;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Entite;
use App\Domaines\Droits\Permission;
use App\Domaines\Droits\Role;
use App\Domaines\Migration\PreparationDuTest;
use App\Domaines\Pians\Pians;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Les rôles de départ, à partir des boquettes reprises de l'annuaire (ici : fausses personnes). */
class RolesDeDepartTest extends TestCase
{
    use RefreshDatabase;

    private function bar(string $slug, Entite $entite = Entite::Asso): Pians
    {
        return Pians::create(['nom' => $slug, 'slug' => $slug, 'entite' => $entite, 'a_une_caisse' => false]);
    }

    /** Une boquette comme la crée MigrationAnnuaire : des niveaux, aucun droit. */
    private function boquette(string $nom, array $membres): Role
    {
        $role = Role::create(['nom' => $nom, 'slug' => strtolower($nom).'-annuaire', 'permissions_autorisees' => [], 'gestion_deleguee' => false]);
        $rang = 0;
        foreach ($membres as $grade => $pg) {
            $niveau = $role->niveaux()->create(['nom' => $grade, 'rang' => ++$rang, 'est_chef' => $rang === 1, 'permissions' => []]);
            $role->membres()->create(['pg_id' => $pg->id, 'niveau_id' => $niveau->id]);
        }

        return $role;
    }

    public function test_une_boquette_devient_le_role_de_son_bar_avec_des_droits_par_grade(): void
    {
        $bar = $this->bar('bb');
        [$chef, $harpags, $membre] = Pg::factory()->count(3)->create()->all();
        $role = $this->boquette('BB', ['Chef²' => $chef, "Harpag'ss" => $harpags, 'Motiv’ss' => $membre]);

        app(PreparationDuTest::class)->preparer();

        $this->assertSame($bar->id, $role->refresh()->pians_id);
        $this->assertSame(1, Role::where('nom', 'BB')->count());
        $this->assertTrue($chef->aLaPermission(Permission::GererStock, $bar));
        $this->assertTrue($harpags->aLaPermission(Permission::VoirStats, $bar));
        $this->assertFalse($harpags->aLaPermission(Permission::GererStock, $bar));
        $this->assertTrue($membre->aLaPermission(Permission::Buquer, $bar));
        $this->assertFalse($membre->aLaPermission(Permission::VoirStats, $bar));
        $this->assertTrue(Pg::where('email', 'bb@example.test')->firstOrFail()->aLaPermission(Permission::GererStock, $bar));
    }

    public function test_les_bars_ecartes_n_ont_ni_role_ni_caisse(): void
    {
        $cerf = $this->bar('cerf');

        app(PreparationDuTest::class)->preparer();

        $this->assertSame(0, Role::where('pians_id', $cerf->id)->count());
        $this->assertFalse($cerf->refresh()->a_une_caisse);
        $this->assertFalse(Pg::where('email', 'cerf@example.test')->exists());
    }

    public function test_les_tresoriers_sont_retrouves_par_buque_et_fams(): void
    {
        $tresorier = Pg::factory()->create(['buque' => "Fausse Bu'que", 'fams' => '7', 'ancien_id' => 1, 'email' => null]);
        Pg::factory()->create(['buque' => 'Double', 'fams' => '1', 'ancien_id' => 2]);
        Pg::factory()->create(['buque' => 'Double', 'fams' => '2', 'ancien_id' => 3]);

        $preparation = app(PreparationDuTest::class);
        $preparation->preparer(['Faussebuque', 'Double', 'Personne 5']);

        $role = Role::where('nom', 'Trésorier Asso')->firstOrFail();
        $this->assertTrue($role->membres()->where('pg_id', $tresorier->id)->exists());
        $this->assertTrue($tresorier->aLaPermission(Permission::Tresorerie, entite: Entite::Asso));
        $this->assertCount(2, $preparation->avertissements());
    }

    public function test_retirer_archive_les_comptes_de_demo_sauf_l_admin(): void
    {
        $bar = $this->bar('bb');
        $preparation = app(PreparationDuTest::class);
        $preparation->preparer();

        $preparation->retirer();

        $demo = Pg::where('email', 'bb@example.test')->firstOrFail();
        $this->assertSame(EtatCompte::Archive, $demo->etat);
        $this->assertFalse($demo->aLaPermission(Permission::Buquer, $bar));
        $this->assertSame(EtatCompte::Actif, Pg::where('email', 'admin@example.test')->value('etat'));
    }
}
