<?php

namespace Tests\Feature\Migration;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Reglages\Reglages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class NettoyageCopieDeProdTest extends TestCase
{
    use RefreshDatabase;

    private function copieDeProd(): Pg
    {
        Reglages::definir('helloasso.organisation', 'organisation-de-prod', null);
        Reglages::definir('helloasso.client_secret', 'secret-de-prod', null);
        Reglages::definir('rechargement.helloasso_actif', 1, null);
        Reglages::definir('rechargement.qr_caisse_actif', 1, null);

        $pg = Pg::factory()->create();
        $pg->forceFill(['pin_hmac' => str_repeat('a', 64), 'pin_longueur' => 3, 'pin_genere_le' => now(), 'remember_token' => 'jeton'])->save();
        DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => 0, 'created_at' => 0]);
        DB::table('sessions')->insert(['id' => 'session-de-prod', 'payload' => '', 'last_activity' => 0]);

        return $pg;
    }

    public function test_rien_de_la_prod_ne_peut_plus_partir_encaisser_ou_connecter(): void
    {
        $pg = $this->copieDeProd();

        $this->artisan('mytbk:nettoyer-copie-de-prod --confirmer')->assertSuccessful();

        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(0, DB::table('sessions')->count());
        $this->assertSame(0, DB::table('reglages')->where('cle', 'like', 'helloasso.%')->count());
        $this->assertSame(0, (int) Reglages::valeur('rechargement.helloasso_actif'));
        $this->assertSame(0, (int) Reglages::valeur('rechargement.qr_caisse_actif'));

        $pg->refresh();
        $this->assertNull($pg->pin_hmac);
        $this->assertNull($pg->pin_genere_le);
        $this->assertNull($pg->remember_token);
        // Les comptes gardent leur adresse et leur mot de passe : les testeurs se connectent comme d'habitude.
        $this->assertNotNull($pg->email);
        $this->assertNotNull($pg->password);
        $this->assertDatabaseHas('historique', ['action' => 'test.copie_de_prod_nettoyee']);
    }

    public function test_refuse_tant_que_les_mails_partent(): void
    {
        $this->copieDeProd();
        config(['mail.default' => 'smtp']);

        $this->artisan('mytbk:nettoyer-copie-de-prod --confirmer')->assertFailed();

        $this->assertSame(1, DB::table('jobs')->count());
    }

    public function test_sans_confirmer_rien_ne_change(): void
    {
        $this->copieDeProd();

        $this->artisan('mytbk:nettoyer-copie-de-prod')->assertFailed();

        $this->assertSame(1, DB::table('sessions')->count());
    }

    public function test_refuse_en_prod(): void
    {
        $this->copieDeProd();
        $this->app->detectEnvironment(fn () => 'production');

        $this->artisan('mytbk:nettoyer-copie-de-prod --confirmer')->assertFailed();

        $this->assertSame(1, DB::table('jobs')->count());
    }
}
