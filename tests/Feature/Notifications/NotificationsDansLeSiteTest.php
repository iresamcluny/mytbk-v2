<?php

namespace Tests\Feature\Notifications;

use App\Domaines\Amphis\ReservationNotification;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Notifications\Avis;
use App\Domaines\Notifications\TypeNotification;
use App\Domaines\Rgpd\PurgeDonnees;
use App\Livewire\Mytbk\MonCompte;
use App\Livewire\Notifications\Bandeau;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Les notifications s'affichent dans le site ; le mail est un choix du PG. */
class NotificationsDansLeSiteTest extends TestCase
{
    use RefreshDatabase;

    public function test_par_defaut_la_notification_va_dans_le_site_sans_mail(): void
    {
        $pg = Pg::factory()->create(['email' => 'a@example.test']);

        $this->assertSame(['database'], $pg->canauxDeNotification());
    }

    public function test_le_pg_peut_demander_aussi_le_mail(): void
    {
        $pg = Pg::factory()->create(['email' => 'a@example.test']);

        Livewire::actingAs($pg)->test(MonCompte::class)
            ->set('notificationsMail', true)
            ->call('enregistrerNotifications');

        $this->assertSame(['database', 'mail'], $pg->fresh()->canauxDeNotification());
    }

    public function test_sans_adresse_pas_de_canal_mail(): void
    {
        $pg = Pg::factory()->create(['email' => null, 'notifications_mail' => true]);

        $this->assertSame(['database'], $pg->canauxDeNotification());
    }

    public function test_le_bandeau_montre_puis_marque_lu(): void
    {
        $pg = Pg::factory()->create();
        $pg->notify(new ReservationNotification('amphi confirmé', 'Ta réservation est confirmée.'));

        $test = Livewire::actingAs($pg)->test(Bandeau::class)
            ->assertSee('Amphi confirmé')
            ->assertSee('Ta réservation est confirmée.');

        $id = $pg->unreadNotifications()->first()->id;
        $test->call('lire', $id)->assertDontSee('Amphi confirmé');
        $this->assertSame(0, $pg->unreadNotifications()->count());
    }

    public function test_chaque_notification_a_ses_boutons_voir_et_effacer(): void
    {
        $pg = Pg::factory()->create();
        $pg->notify(new ReservationNotification('Première', 'x'));
        $pg->notify(new ReservationNotification('Seconde', 'y'));

        $test = Livewire::actingAs($pg)->test(Bandeau::class)
            ->assertSee('Voir')
            ->assertSee('Effacer')
            ->assertSee('Tout effacer')
            ->assertDontSee('Compris');
        $this->assertSame(2, substr_count($test->html(), 'data-test="notification-voir"'));
        $this->assertSame(2, substr_count($test->html(), 'data-test="notification-lue"'));

        $test->call('toutLire')->assertDontSee('Première')->assertDontSee('Seconde');
    }

    public function test_pas_de_bouton_voir_quand_la_notification_mene_a_l_accueil_ou_l_on_est_deja(): void
    {
        $pg = Pg::factory()->create();
        $pg->notify(new Avis(TypeNotification::Recharge, 'Compte rechargé', 'Ton compte Asso a reçu 20,00 €.', route('accueil')));

        Livewire::actingAs($pg)->test(Bandeau::class)
            ->assertSee('Compte rechargé')
            ->assertSeeHtml('data-test="notification-lue"')
            ->assertDontSeeHtml('data-test="notification-voir"');
    }

    public function test_on_ne_marque_pas_lue_la_notification_d_un_autre(): void
    {
        $autre = Pg::factory()->create();
        $autre->notify(new ReservationNotification('Secret', 'Pour un autre.'));
        $pg = Pg::factory()->create();

        Livewire::actingAs($pg)->test(Bandeau::class)->call('lire', $autre->unreadNotifications()->first()->id);

        $this->assertSame(1, $autre->unreadNotifications()->count());
    }

    public function test_la_purge_efface_les_notifications_lues_depuis_longtemps(): void
    {
        $pg = Pg::factory()->create();
        $pg->notify(new ReservationNotification('Ancienne', 'x'));
        $pg->notify(new ReservationNotification('Récente', 'y'));
        $pg->notify(new ReservationNotification('Non lue', 'z'));
        $toutes = $pg->notifications()->get();
        $toutes[0]->forceFill(['read_at' => now()->subDays(40)])->save();
        $toutes[1]->forceFill(['read_at' => now()->subDays(2)])->save();

        app(PurgeDonnees::class)->purger();

        $this->assertSame(2, $pg->notifications()->count());
    }

    public function test_l_accueil_affiche_le_bandeau(): void
    {
        $pg = Pg::factory()->create();
        $pg->notify(new ReservationNotification('Amphi déplacé', 'Nouvelle heure.'));

        $this->actingAs($pg)->get(route('accueil'))->assertSee('Amphi déplacé');
    }

    public function test_l_accueil_montre_deux_notifications_puis_voir_plus_avec_le_nombre_restant(): void
    {
        $pg = Pg::factory()->create();
        foreach (range(1, 12) as $i) {
            $pg->notify(new Avis(TypeNotification::Compte, "Avis $i", 'Texte'));
        }

        $bandeau = Livewire::actingAs($pg)->test(Bandeau::class)->assertSee('Voir plus (10)')->assertSee('Tout effacer (12)');
        $this->assertSame(2, substr_count($bandeau->html(), 'data-test="notification"'));

        $bandeau->call('voirPlus')->assertDontSee('Voir plus');
        $this->assertSame(12, substr_count($bandeau->html(), 'data-test="notification"'));
    }
}
