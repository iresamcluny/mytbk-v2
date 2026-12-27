<?php

namespace Tests\Feature\Migration;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Droits\Role;
use App\Domaines\Migration\PreparationDuTest;
use App\Domaines\Pians\Pians;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Comptes de démo du site de test, après la reprise des vraies données (ici : fausses). */
class PreparationDuTestTest extends TestCase
{
    use RefreshDatabase;

    public function test_cree_les_comptes_de_demo_et_le_role_des_bars_repris(): void
    {
        $bar = Pians::create(['nom' => 'Bar repris', 'slug' => 'bar-repris', 'entite' => Entite::Asso, 'a_une_caisse' => false]);

        $comptes = app(PreparationDuTest::class)->preparer();

        $adresses = array_column($comptes, 0);
        $this->assertContains('admin@example.test', $adresses);
        $this->assertContains('bar-repris@example.test', $adresses);
        $this->assertTrue(Hash::check('password', Pg::where('email', 'admin@example.test')->value('password')));

        $bar->refresh();
        $this->assertTrue($bar->a_une_caisse);
        $this->assertTrue($bar->caisses()->exists());
        $chef = Pg::where('email', 'bar-repris@example.test')->firstOrFail();
        $this->assertTrue(Role::where('pians_id', $bar->id)->firstOrFail()->membres()->where('pg_id', $chef->id)->exists());
        $this->assertSame(2000, app(Journal::class)->solde(Entite::Asso, Pg::where('email', 'pg@example.test')->value('id')));
    }

    public function test_peut_etre_relance_sans_doublon(): void
    {
        Pians::create(['nom' => 'Bar repris', 'slug' => 'bar-repris', 'entite' => Entite::Asso, 'a_une_caisse' => false]);

        $premiere = app(PreparationDuTest::class)->preparer();
        $seconde = app(PreparationDuTest::class)->preparer();

        $this->assertSame(1, Role::where('nom', 'Bar repris')->count());
        $this->assertSame(1, Pg::where('email', 'pg@example.test')->count());
        $this->assertSame(2000, app(Journal::class)->solde(Entite::Asso, Pg::where('email', 'pg@example.test')->value('id')));
        // La liste rappelle tous les comptes de démo, sans en créer de nouveaux.
        $this->assertSame($premiere, $seconde);
        $this->assertSame(1, Pg::where('email', 'bar-repris@example.test')->count());
    }

    public function test_refuse_en_production(): void
    {
        $this->app['env'] = 'production';

        $this->artisan('mytbk:preparer-test')->assertFailed();
        $this->assertFalse(Pg::where('email', 'admin@example.test')->exists());
    }
}
