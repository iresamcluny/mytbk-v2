<?php

namespace Tests\Feature\Annuaire;

use App\Domaines\Annuaire\AlerteEmailNotification;
use App\Domaines\Annuaire\ChangementEmail;
use App\Domaines\Annuaire\ConfirmationEmailNotification;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Rgpd\DonneesPersonnelles;
use App\Livewire\Mytbk\MonCompte;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Tests\TestCase;

class ChangementEmailTest extends TestCase
{
    use RefreshDatabase;

    private function demander(Pg $pg, string $email = 'nouveau@example.test', string $mdp = 'password'): void
    {
        Livewire::actingAs($pg)->test(MonCompte::class)
            ->set('nouvelEmail', $email)->set('motDePasseEmail', $mdp)
            ->call('demanderChangementEmail');
    }

    private function jeton(): string
    {
        $jeton = '';
        Notification::assertSentOnDemand(ConfirmationEmailNotification::class, function ($n) use (&$jeton) {
            $jeton = $n->jeton;

            return true;
        });

        return $jeton;
    }

    public function test_la_demande_envoie_le_lien_au_nouveau_mail_et_previent_l_ancien_sans_rien_changer(): void
    {
        Notification::fake();
        $pg = Pg::factory()->create(['email' => 'ancien@example.test']);

        $this->demander($pg);

        Notification::assertSentOnDemand(ConfirmationEmailNotification::class, fn ($n, $canaux, $notifiable) => $notifiable->routes['mail'] === 'nouveau@example.test');
        Notification::assertSentOnDemand(AlerteEmailNotification::class, fn ($n, $canaux, $notifiable) => $notifiable->routes['mail'] === 'ancien@example.test' && $n->quoi === 'demande');
        $this->assertSame('ancien@example.test', $pg->fresh()->email);
        $this->assertDatabaseHas('changements_email', ['pg_id' => $pg->id, 'nouvel_email' => 'nouveau@example.test']);
        $this->assertDatabaseHas('historique', ['action' => 'annuaire.email_demande', 'sujet_id' => $pg->id]);
    }

    public function test_un_mauvais_mot_de_passe_ne_declenche_rien(): void
    {
        Notification::fake();
        $pg = Pg::factory()->create();

        Livewire::actingAs($pg)->test(MonCompte::class)
            ->set('nouvelEmail', 'nouveau@example.test')->set('motDePasseEmail', 'faux')
            ->call('demanderChangementEmail')
            ->assertSet('erreurEmail', 'Mot de passe incorrect.')
            ->assertSet('motDePasseEmail', '');

        Notification::assertNothingSent();
        $this->assertDatabaseCount('changements_email', 0);
    }

    public function test_adresse_invalide_identique_ou_deja_prise_est_refusee(): void
    {
        Notification::fake();
        $pg = Pg::factory()->create(['email' => 'moi@example.test']);
        Pg::factory()->create(['email' => 'pris@example.test']);

        foreach (['pas-une-adresse', 'MOI@example.test', 'PRIS@example.test'] as $email) {
            Livewire::actingAs($pg)->test(MonCompte::class)
                ->set('nouvelEmail', $email)->set('motDePasseEmail', 'password')
                ->call('demanderChangementEmail')
                ->assertNotSet('erreurEmail', null);
        }

        Notification::assertNothingSent();
        $this->assertDatabaseCount('changements_email', 0);
    }

    public function test_le_lien_signe_change_l_adresse_previent_l_ancienne_et_efface_ses_liens_de_reinitialisation(): void
    {
        Notification::fake();
        $pg = Pg::factory()->create(['email' => 'ancien@example.test']);
        DB::table('password_reset_tokens')->insert(['email' => 'ancien@example.test', 'token' => 'x', 'created_at' => now()]);
        $this->demander($pg);
        $lien = URL::temporarySignedRoute('settings.email.confirmer', now()->addMinutes(10), ['jeton' => $this->jeton()]);

        $this->actingAs($pg)->get($lien)->assertRedirect(route('settings.compte'))->assertSessionHas('message');

        $this->assertSame('nouveau@example.test', $pg->fresh()->email);
        $this->assertDatabaseCount('changements_email', 0);
        $this->assertDatabaseCount('password_reset_tokens', 0);
        $this->assertDatabaseHas('historique', ['action' => 'annuaire.email_modifie', 'sujet_id' => $pg->id]);
        Notification::assertSentOnDemand(AlerteEmailNotification::class, fn ($n, $canaux, $notifiable) => $n->quoi === 'fait' && $notifiable->routes['mail'] === 'ancien@example.test');
    }

    public function test_le_lien_exige_la_signature_et_la_connexion(): void
    {
        Notification::fake();
        $pg = Pg::factory()->create();
        $this->demander($pg);
        $jeton = $this->jeton();

        $this->actingAs($pg)->get(route('settings.email.confirmer', ['jeton' => $jeton]))->assertForbidden();

        $lien = URL::temporarySignedRoute('settings.email.confirmer', now()->addMinutes(10), ['jeton' => $jeton]);
        auth()->logout();
        $this->get($lien)->assertRedirect(route('login'));
        $this->assertNotSame('nouveau@example.test', $pg->fresh()->email);
    }

    public function test_le_lien_d_un_autre_pg_ne_marche_pas(): void
    {
        Notification::fake();
        $pg = Pg::factory()->create();
        $autre = Pg::factory()->create(['email' => 'autre@example.test']);
        $this->demander($pg);
        $lien = URL::temporarySignedRoute('settings.email.confirmer', now()->addMinutes(10), ['jeton' => $this->jeton()]);

        $this->actingAs($autre)->get($lien)->assertSessionHas('erreur-email');

        $this->assertSame('autre@example.test', $autre->fresh()->email);
        $this->assertNotSame('nouveau@example.test', $pg->fresh()->email);
    }

    public function test_une_demande_expiree_ou_annulee_ne_confirme_rien(): void
    {
        Notification::fake();
        $pg = Pg::factory()->create();
        $this->demander($pg);
        $jeton = $this->jeton();
        $lien = URL::temporarySignedRoute('settings.email.confirmer', now()->addMinutes(10), ['jeton' => $jeton]);

        $this->travel(2)->hours();
        $lienFrais = URL::temporarySignedRoute('settings.email.confirmer', now()->addMinutes(10), ['jeton' => $jeton]);
        $this->actingAs($pg)->get($lienFrais)->assertSessionHas('erreur-email');
        $this->assertNotSame('nouveau@example.test', $pg->fresh()->email);

        $this->travelBack();
        $this->demander($pg);
        Livewire::actingAs($pg)->test(MonCompte::class)->call('annulerChangementEmail');
        $this->assertDatabaseCount('changements_email', 0);
        $this->actingAs($pg)->get($lien)->assertSessionHas('erreur-email');
    }

    public function test_une_adresse_prise_entre_la_demande_et_la_confirmation_est_refusee(): void
    {
        Notification::fake();
        $pg = Pg::factory()->create();
        $this->demander($pg);
        $lien = URL::temporarySignedRoute('settings.email.confirmer', now()->addMinutes(10), ['jeton' => $this->jeton()]);
        Pg::factory()->create(['email' => 'nouveau@example.test']);

        $this->actingAs($pg)->get($lien)->assertSessionHas('erreur-email');

        $this->assertNotSame('nouveau@example.test', $pg->fresh()->email);
    }

    public function test_cinq_essais_par_heure_au_plus(): void
    {
        Notification::fake();
        $pg = Pg::factory()->create();

        for ($i = 0; $i < 5; $i++) {
            $this->demander($pg, 'x@example.test', 'faux');
        }
        $this->demander($pg);

        Notification::assertNothingSent();
    }

    public function test_l_anonymisation_efface_la_demande_en_attente(): void
    {
        Notification::fake();
        $pg = Pg::factory()->create();
        $this->demander($pg);

        app(DonneesPersonnelles::class)->anonymiser($pg, $this->adminIresam()->id);

        $this->assertDatabaseCount('changements_email', 0);
    }

    public function test_la_page_montre_la_demande_en_attente(): void
    {
        Notification::fake();
        $pg = Pg::factory()->create();
        app(ChangementEmail::class)->demander($pg, 'password', 'nouveau@example.test');

        Livewire::actingAs($pg)->test(MonCompte::class)->assertSee('nouveau@example.test')->assertSeeHtml('data-test="email-en-attente"');
    }

    /** Lien touché deux fois dans le mail : l'adresse est déjà changée, il ne faut pas faire croire à un échec. */
    public function test_le_lien_ouvert_une_deuxieme_fois_dit_qu_il_a_deja_servi(): void
    {
        Notification::fake();
        $pg = Pg::factory()->create(['email' => 'ancien@example.test']);
        $this->demander($pg);
        $lien = URL::temporarySignedRoute('settings.email.confirmer', now()->addHour(), ['jeton' => $this->jeton()]);

        $this->actingAs($pg)->get($lien)->assertSessionHas('message');
        $this->get($lien)->assertRedirect(route('settings.compte').'#adresse-mail')
            ->assertSessionHas('erreur-email', fn (string $m) => str_contains($m, 'a déjà servi'));

        $this->assertSame('nouveau@example.test', $pg->fresh()->email);
    }
}
