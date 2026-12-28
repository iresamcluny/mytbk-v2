<?php

namespace Tests\Feature\Annuaire;

use App\Domaines\Annuaire\AlerteEmailNotification;
use App\Domaines\Annuaire\BienvenueNotification;
use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Droits\Permission;
use App\Domaines\Historique\Historique;
use App\Livewire\Annuaire\FichePg;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Un PG sans mail, ou qui a perdu sa boîte et son mot de passe, est dépanné
 * par un admin depuis sa fiche (décision du 08/12/2026) : saisir ou corriger
 * l'adresse, puis renvoyer le mail d'accès.
 */
class AccesDepanneParLAdminTest extends TestCase
{
    use RefreshDatabase;

    private function gestionnaire(): Pg
    {
        $pg = Pg::factory()->create();
        $this->donnerRole($pg, [Permission::GererComptes]);

        return $pg;
    }

    public function test_l_admin_saisit_le_mail_d_un_compte_qui_n_en_a_pas(): void
    {
        Notification::fake();
        $pg = Pg::factory()->create(['email' => null]);
        $this->actingAs($admin = $this->gestionnaire());

        Livewire::test(FichePg::class, ['pg' => $pg])
            ->assertSee('sans adresse mail')
            ->assertDontSeeHtml('data-test="renvoyer-acces"')
            ->set('nouvelEmail', '  Nouveau.Pg@Example.test ')
            ->call('changerEmail')
            ->assertHasNoErrors()
            ->assertSet('nouvelEmail', '')
            ->assertSee('Adresse mail changée')
            ->assertSeeHtml('data-test="renvoyer-acces"');

        $this->assertSame('nouveau.pg@example.test', $pg->refresh()->email);
        $ligne = Historique::de($pg)->where('action', 'compte.email_change')->sole();
        $this->assertSame($admin->id, $ligne->auteur_pg_id);
        $this->assertStringNotContainsString('example.test', json_encode($ligne->details));
        Notification::assertNothingSent();
    }

    public function test_l_ancienne_adresse_est_prevenue_et_ses_liens_ne_servent_plus(): void
    {
        Notification::fake();
        $pg = Pg::factory()->create(['email' => 'ancien@example.test']);
        DB::table('password_reset_tokens')->insert(['email' => 'ancien@example.test', 'token' => 'x', 'created_at' => now()]);
        $this->actingAs($this->gestionnaire());

        Livewire::test(FichePg::class, ['pg' => $pg])->set('nouvelEmail', 'neuf@example.test')->call('changerEmail')->assertHasNoErrors();

        $this->assertSame('neuf@example.test', $pg->refresh()->email);
        $this->assertSame(0, DB::table('password_reset_tokens')->count());
        Notification::assertSentOnDemand(
            AlerteEmailNotification::class,
            fn (AlerteEmailNotification $n, array $canaux, AnonymousNotifiable $a) => $a->routes['mail'] === 'ancien@example.test' && $n->quoi === AlerteEmailNotification::FAIT,
        );
    }

    public function test_une_adresse_deja_prise_ou_mal_ecrite_est_refusee(): void
    {
        Pg::factory()->create(['email' => 'pris@example.test']);
        $pg = Pg::factory()->create(['email' => 'moi@example.test']);
        $this->actingAs($this->gestionnaire());
        $fiche = Livewire::test(FichePg::class, ['pg' => $pg]);

        $fiche->set('nouvelEmail', 'PRIS@example.test')->call('changerEmail')->assertHasErrors('nouvelEmail');
        $fiche->set('nouvelEmail', 'pas une adresse')->call('changerEmail')->assertHasErrors('nouvelEmail');
        $fiche->set('nouvelEmail', '')->call('changerEmail')->assertHasErrors('nouvelEmail');

        $this->assertSame('moi@example.test', $pg->refresh()->email);
    }

    public function test_le_mail_d_acces_part_a_l_adresse_du_compte_et_c_est_note(): void
    {
        Notification::fake();
        $pg = Pg::factory()->create();
        $this->actingAs($this->gestionnaire());

        Livewire::test(FichePg::class, ['pg' => $pg])->call('renvoyerLAcces')->assertHasNoErrors();

        Notification::assertSentTo($pg, BienvenueNotification::class, fn (BienvenueNotification $n) => $n->renvoi
            && str_contains(implode(' ', $n->toMail($pg)->introLines), 'Un admin t’envoie ce lien'));
        $this->assertSame(1, Historique::de($pg)->where('action', 'compte.acces_renvoye')->count());
    }

    public function test_pas_de_mail_d_acces_sans_adresse_ni_pour_un_compte_desactive_ni_plus_de_trois_par_heure(): void
    {
        Notification::fake();
        $this->actingAs($this->gestionnaire());

        Livewire::test(FichePg::class, ['pg' => Pg::factory()->create(['email' => null])])->call('renvoyerLAcces')->assertHasErrors('acces');
        Livewire::test(FichePg::class, ['pg' => Pg::factory()->create(['etat' => EtatCompte::Desactive])])->call('renvoyerLAcces')->assertHasErrors('acces');
        Notification::assertNothingSent();

        $fiche = Livewire::test(FichePg::class, ['pg' => $pg = Pg::factory()->create()]);
        $fiche->call('renvoyerLAcces')->call('renvoyerLAcces')->call('renvoyerLAcces')->assertHasNoErrors();
        $fiche->call('renvoyerLAcces')->assertHasErrors('acces');
        Notification::assertSentToTimes($pg, BienvenueNotification::class, 3);
    }

    public function test_un_gestionnaire_ne_touche_pas_a_l_acces_d_un_admin_iresam_ni_au_sien(): void
    {
        Notification::fake();
        $admin = $this->adminIresam();
        $ancien = $admin->email;
        $this->actingAs($moi = $this->gestionnaire());

        Livewire::test(FichePg::class, ['pg' => $admin])
            ->assertDontSeeHtml('data-test="nouvel-email"')
            ->set('nouvelEmail', 'pirate@example.test')->call('changerEmail')->assertHasErrors('nouvelEmail')
            ->call('renvoyerLAcces')->assertHasErrors('acces');
        Livewire::test(FichePg::class, ['pg' => $moi])->set('nouvelEmail', 'moi2@example.test')->call('changerEmail')->assertHasErrors('nouvelEmail');

        $this->assertSame($ancien, $admin->refresh()->email);
        Notification::assertNothingSent();

        // Un admin iresam, lui, dépanne un autre admin iresam.
        $this->actingAs($this->adminIresam());
        Livewire::test(FichePg::class, ['pg' => $admin])->set('nouvelEmail', 'admin2@example.test')->call('changerEmail')->assertHasNoErrors();
        $this->assertSame('admin2@example.test', $admin->refresh()->email);
    }

    /** Sinon il suffisait de mettre sa propre adresse sur le compte d'un trésorier pour y entrer. */
    public function test_l_acces_de_quelqu_un_qui_a_un_role_ne_se_change_que_par_un_admin_iresam(): void
    {
        Notification::fake();
        $tresorier = Pg::factory()->create(['email' => 'tresorier@example.test']);
        $this->donnerRole($tresorier, [Permission::Tresorerie]);

        $this->actingAs($this->gestionnaire());
        Livewire::test(FichePg::class, ['pg' => $tresorier])
            ->set('nouvelEmail', 'pirate@example.test')->call('changerEmail')->assertHasErrors('nouvelEmail')
            ->call('renvoyerLAcces')->assertHasErrors('acces');
        $this->assertSame('tresorier@example.test', $tresorier->refresh()->email);

        $this->actingAs($this->adminIresam());
        Livewire::test(FichePg::class, ['pg' => $tresorier])->set('nouvelEmail', 'neuf@example.test')->call('changerEmail')->assertHasNoErrors();
    }

    public function test_sans_le_droit_de_gerer_les_comptes_rien_ne_change(): void
    {
        $pg = Pg::factory()->create(['email' => 'moi@example.test']);
        $this->actingAs(Pg::factory()->create());

        Livewire::test(FichePg::class, ['pg' => $pg])->set('nouvelEmail', 'x@example.test')->call('changerEmail')->assertForbidden();
        Livewire::test(FichePg::class, ['pg' => $pg])->call('renvoyerLAcces')->assertForbidden();

        $this->assertSame('moi@example.test', $pg->refresh()->email);
    }
}
