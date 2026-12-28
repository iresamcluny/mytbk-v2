<?php

namespace Tests\Feature\Auth;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Annuaire\SessionsDuPg;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Livewire\Volt\Volt;
use Tests\TestCase;

/** Changer de mot de passe ferme les connexions ouvertes ailleurs. */
class AutresConnexionsTest extends TestCase
{
    use RefreshDatabase;

    private function connexionAilleurs(Pg $pg): void
    {
        DB::table('sessions')->insert(['id' => 'ailleurs-'.$pg->id, 'user_id' => $pg->id, 'payload' => '', 'last_activity' => time()]);
    }

    public function test_depuis_mon_compte(): void
    {
        $pg = Pg::factory()->create(['password' => Hash::make('password')]);
        $autre = Pg::factory()->create();
        $pg->forceFill(['remember_token' => 'ancien-jeton'])->save();
        $this->connexionAilleurs($pg);
        $this->connexionAilleurs($autre);

        Volt::actingAs($pg)->test('settings.password')
            ->set('current_password', 'password')
            ->set('password', 'nouveau-mot-de-passe')
            ->set('password_confirmation', 'nouveau-mot-de-passe')
            ->call('updatePassword')
            ->assertHasNoErrors();

        $this->assertSame(0, DB::table('sessions')->where('user_id', $pg->id)->count());
        $this->assertSame(1, DB::table('sessions')->where('user_id', $autre->id)->count());
        $this->assertNotSame('ancien-jeton', $pg->refresh()->remember_token);
        $this->assertAuthenticatedAs($pg);
    }

    public function test_avec_le_lien_mot_de_passe_oublie(): void
    {
        $pg = Pg::factory()->create();
        $this->connexionAilleurs($pg);

        Volt::test('auth.reset-password', ['token' => Password::broker()->createToken($pg)])
            ->set('email', $pg->email)
            ->set('password', 'nouveau-mot-de-passe')
            ->set('password_confirmation', 'nouveau-mot-de-passe')
            ->call('resetPassword')
            ->assertHasNoErrors();

        $this->assertSame(0, DB::table('sessions')->where('user_id', $pg->id)->count());
    }

    /** « Rester connecté » coché : la page où l'on vient de changer son mot de passe doit continuer de marcher. */
    public function test_la_page_ouverte_n_est_pas_expiree_apres_le_changement(): void
    {
        $pg = Pg::factory()->create();
        $this->actingAs($pg);
        session()->start();
        $jeton = session()->token();
        request()->cookies->set(Auth::guard('web')->getRecallerName(), 'coche');

        app(SessionsDuPg::class)->fermerLesAutres($pg);

        $this->assertSame($jeton, session()->token());
        $this->assertAuthenticatedAs($pg);
    }
}
