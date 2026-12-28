<?php

namespace Tests\Feature\Auth;

use App\Domaines\Annuaire\Pg;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class ConnexionParIdentifiantTest extends TestCase
{
    use RefreshDatabase;

    private function connecter(string $saisie, string $motDePasse)
    {
        return Volt::test('auth.login')->set('identifiant', $saisie)->set('password', $motDePasse)->call('login');
    }

    public function test_un_pg_sans_mail_se_connecte_avec_son_identifiant(): void
    {
        $pg = Pg::factory()->create(['email' => null, 'identifiant' => 'Jean Essai', 'password' => 'secret-fictif']);

        $this->connecter(' jean essai ', 'secret-fictif')->assertHasNoErrors();

        $this->assertAuthenticatedAs($pg);
    }

    public function test_avec_un_mail_et_un_identifiant_les_deux_marchent(): void
    {
        $pg = Pg::factory()->create(['email' => 'deux@example.test', 'identifiant' => 'les-deux', 'password' => 'secret-fictif']);

        $this->connecter('les-deux', 'secret-fictif')->assertHasNoErrors();
        $this->assertAuthenticatedAs($pg);
        auth()->logout();

        $this->connecter('Deux@Example.test', 'secret-fictif')->assertHasNoErrors();
        $this->assertAuthenticatedAs($pg);
    }

    public function test_deux_homonymes_sont_departages_par_leur_mot_de_passe(): void
    {
        Pg::factory()->create(['identifiant' => 'homonyme', 'password' => 'premier-fictif']);
        $second = Pg::factory()->create(['identifiant' => 'homonyme', 'password' => 'second-fictif']);

        $this->connecter('homonyme', 'second-fictif')->assertHasNoErrors();

        $this->assertAuthenticatedAs($second);
    }

    public function test_deux_homonymes_au_meme_mot_de_passe_ne_sont_pas_devines(): void
    {
        Pg::factory()->count(2)->create(['identifiant' => 'homonyme', 'password' => 'meme-fictif']);

        $this->connecter('homonyme', 'meme-fictif')->assertHasErrors('identifiant');

        $this->assertGuest();
    }

    public function test_un_mauvais_mot_de_passe_est_refuse(): void
    {
        Pg::factory()->create(['identifiant' => 'quelquun', 'password' => 'secret-fictif']);

        $this->connecter('quelquun', 'autre')->assertHasErrors('identifiant');

        $this->assertGuest();
    }

    /** Dans l'ancien MyTBK, un identifiant pouvait être une adresse mail : ce n'est pas le mail du nouveau compte. */
    public function test_un_ancien_identifiant_qui_est_un_mail_marche(): void
    {
        $pg = Pg::factory()->create(['email' => null, 'identifiant' => 'ancien@example.test', 'password' => 'secret-fictif']);

        $this->connecter('ancien@example.test', 'secret-fictif')->assertHasNoErrors();

        $this->assertAuthenticatedAs($pg);
    }

    public function test_les_espaces_insecables_d_un_copier_coller_ne_genent_pas(): void
    {
        $pg = Pg::factory()->create(['identifiant' => 'colle', 'password' => 'secret-fictif']);

        $this->connecter("\u{00A0}colle\u{00A0}", 'secret-fictif')->assertHasNoErrors();

        $this->assertAuthenticatedAs($pg);
    }
}
