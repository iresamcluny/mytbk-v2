<?php

namespace Tests\Feature\Auth;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt as LivewireVolt;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
    }

    public function test_users_can_authenticate_using_the_login_screen(): void
    {
        $pg = Pg::factory()->create();

        $response = LivewireVolt::test('auth.login')
            ->set('identifiant', $pg->email)
            ->set('password', 'password')
            ->call('login');

        $response
            ->assertHasNoErrors()
            ->assertRedirect(route('accueil', absolute: false));

        $this->assertAuthenticated();
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        $pg = Pg::factory()->create();

        $this->post('/login', [
            'email' => $pg->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_users_can_logout(): void
    {
        $pg = Pg::factory()->create();

        $response = $this->actingAs($pg)->post('/logout');
        $this->assertGuest();
        $response->assertRedirect('/');
    }

    public function test_un_mauvais_identifiant_affiche_un_message(): void
    {
        $pg = Pg::factory()->create();

        LivewireVolt::test('auth.login')
            ->set('identifiant', $pg->email)
            ->set('password', 'faux')
            ->call('login')
            ->assertHasErrors('identifiant')
            ->assertSee(__('auth.failed'));
    }

    /** Refusé sans toucher à la session : sinon l'essai suivant, sur la même page, disait « page expirée ». */
    public function test_un_compte_desactive_est_refuse_et_la_page_reste_utilisable(): void
    {
        $pg = Pg::factory()->create(['etat' => EtatCompte::Desactive]);
        session()->start();
        $jeton = session()->token();

        LivewireVolt::test('auth.login')->set('identifiant', $pg->email)->set('password', 'password')->call('login')
            ->assertHasErrors('identifiant')->assertSee('Ce compte est désactivé');

        $this->assertGuest();
        $this->assertSame($jeton, session()->token());
    }
}
