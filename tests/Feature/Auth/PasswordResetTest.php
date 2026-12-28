<?php

namespace Tests\Feature\Auth;

use App\Domaines\Annuaire\BienvenueNotification;
use App\Domaines\Annuaire\MotDePasseOublieNotification;
use App\Domaines\Annuaire\Pg;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Livewire\Volt\Volt;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_password_link_screen_can_be_rendered(): void
    {
        $response = $this->get('/forgot-password');

        $response->assertStatus(200);
    }

    public function test_reset_password_link_can_be_requested(): void
    {
        Notification::fake();

        $pg = Pg::factory()->create();

        Volt::test('auth.forgot-password')
            ->set('email', $pg->email)
            ->call('sendPasswordResetLink');

        Notification::assertSentTo($pg, MotDePasseOublieNotification::class);
    }

    public function test_reset_password_screen_can_be_rendered(): void
    {
        Notification::fake();

        $pg = Pg::factory()->create();

        Volt::test('auth.forgot-password')
            ->set('email', $pg->email)
            ->call('sendPasswordResetLink');

        Notification::assertSentTo($pg, MotDePasseOublieNotification::class, function ($notification) {
            $response = $this->get('/reset-password/'.$notification->token);

            $response->assertStatus(200);

            return true;
        });
    }

    public function test_password_can_be_reset_with_valid_token(): void
    {
        Notification::fake();

        $pg = Pg::factory()->create();

        Volt::test('auth.forgot-password')
            ->set('email', $pg->email)
            ->call('sendPasswordResetLink');

        Notification::assertSentTo($pg, MotDePasseOublieNotification::class, function ($notification) use ($pg) {
            $response = Volt::test('auth.reset-password', ['token' => $notification->token])
                ->set('email', $pg->email)
                ->set('password', 'password')
                ->set('password_confirmation', 'password')
                ->call('resetPassword');

            $response
                ->assertHasNoErrors()
                ->assertRedirect(route('login', absolute: false));

            return true;
        });
    }

    /** Le mail part par la file : un relais de mail en panne ne donne pas d'erreur 500, et on réessaie. */
    public function test_le_mail_part_par_la_file_et_reessaie_si_l_envoi_echoue(): void
    {
        config(['queue.default' => 'database', 'mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);
        $pg = Pg::factory()->create();

        Volt::test('auth.forgot-password')->set('email', $pg->email)->call('sendPasswordResetLink')->assertHasNoErrors();
        $this->assertSame(1, DB::table('jobs')->count());

        Artisan::call('queue:work', ['--once' => true, '--queue' => 'prioritaire,default']);

        $this->assertSame(1, DB::table('jobs')->count(), 'Le mail refusé attend un nouvel essai.');
        $this->assertSame(0, DB::table('failed_jobs')->count());
    }

    public function test_les_mails_de_compte_sont_en_francais_et_donnent_une_duree_lisible(): void
    {
        $pg = Pg::factory()->create(['prenom' => null, 'buque' => 'Machin']);

        foreach ([new MotDePasseOublieNotification('jeton'), new BienvenueNotification] as $mail) {
            $html = (string) $mail->toMail($pg)->render();

            $this->assertStringContainsString('Salut Machin !', $html);
            $this->assertStringContainsString('24 heures', $html);
            $this->assertStringContainsString('Choisir mon mot de passe', $html);
            $this->assertStringNotContainsString('Reset Password', $html);
        }
    }

    /** Lien ouvert deux fois, ou adresse mal tapée : ne pas annoncer un mail qui ne partira pas. */
    public function test_un_lien_perime_ou_une_adresse_inconnue_disent_de_redemander_un_lien(): void
    {
        $pg = Pg::factory()->create();

        foreach ([$pg->email, 'inconnu@example.test'] as $mail) {
            Volt::test('auth.reset-password', ['token' => 'perime'])
                ->set('email', $mail)
                ->set('password', 'motdepasse1')
                ->set('password_confirmation', 'motdepasse1')
                ->call('resetPassword')
                ->assertHasErrors('email')
                ->assertSee('Ce lien n’est plus valable')
                ->assertSee(route('password.request'));
        }

        $this->get('/reset-password/perime')->assertDontSee('Confirm password');
    }

    /** Resté connecté sur son téléphone, un PG ouvre le lien reçu : il doit voir la page, pas l'accueil. */
    public function test_le_lien_marche_aussi_quand_on_est_encore_connecte(): void
    {
        $pg = Pg::factory()->create();
        $jeton = Password::broker()->createToken($pg);

        $this->actingAs($pg)->get(route('password.reset', ['token' => $jeton, 'email' => $pg->email]))
            ->assertOk()->assertSee('Choisir mon mot de passe');

        Volt::actingAs($pg)->test('auth.reset-password', ['token' => $jeton])
            ->set('email', $pg->email)
            ->set('password', 'motdepasse1')
            ->set('password_confirmation', 'motdepasse1')
            ->call('resetPassword')
            ->assertHasNoErrors()
            ->assertRedirect(route('settings.compte', absolute: false));

        $this->assertTrue(Hash::check('motdepasse1', $pg->fresh()->password));
    }

    /** PC partagé : le compte d'un autre PG y est resté ouvert. Celui qui choisit son mot de passe ne doit pas atterrir dedans. */
    public function test_le_lien_ouvert_dans_la_session_d_un_autre_pg_ferme_cette_session(): void
    {
        $autre = Pg::factory()->create();
        $pg = Pg::factory()->create();
        $jeton = Password::broker()->createToken($pg);

        Volt::actingAs($autre)->test('auth.reset-password', ['token' => $jeton])
            ->set('email', $pg->email)
            ->set('password', 'motdepasse1')
            ->set('password_confirmation', 'motdepasse1')
            ->call('resetPassword')
            ->assertHasNoErrors()
            ->assertRedirect(route('login', absolute: false));

        $this->assertTrue(Hash::check('motdepasse1', $pg->fresh()->password));
        $this->assertGuest();
    }
}
