<?php

namespace Tests\Feature\Notifications;

use App\Domaines\Amphis\ReservationNotification;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Notifications\AbonnementRefuse;
use App\Domaines\Notifications\EnvoiParPush;
use App\Domaines\Notifications\NotificationsPush;
use App\Domaines\Rgpd\DonneesPersonnelles;
use App\Domaines\Rgpd\ExportDonnees;
use App\Livewire\Mytbk\MonCompte;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use NotificationChannels\WebPush\WebPushChannel;
use Tests\TestCase;

/** Notifications poussées sur le téléphone ou le PC, appareil par appareil (§ 7.5). */
class NotificationsPushTest extends TestCase
{
    use RefreshDatabase;

    private const ADRESSE = 'https://fcm.googleapis.com/fcm/send/appareil-1';

    private function brancherLePush(): void
    {
        config(['webpush.vapid.public_key' => 'cle-publique-de-test', 'webpush.vapid.private_key' => 'cle-privee-de-test']);
    }

    private function abonnement(string $adresse = self::ADRESSE): array
    {
        return ['endpoint' => $adresse, 'keys' => ['p256dh' => 'cle-appareil', 'auth' => 'jeton-appareil']];
    }

    public function test_sans_appareil_abonne_pas_de_push(): void
    {
        $this->brancherLePush();

        $this->assertSame(['database'], Pg::factory()->create()->canauxDeNotification());
    }

    public function test_un_appareil_abonne_recoit_le_push(): void
    {
        $this->brancherLePush();
        $pg = Pg::factory()->create();
        app(NotificationsPush::class)->abonner($pg, $this->abonnement());

        $this->assertSame(['database', WebPushChannel::class], $pg->canauxDeNotification());
    }

    public function test_sans_cles_sur_le_serveur_le_push_est_eteint(): void
    {
        $this->brancherLePush();
        $pg = Pg::factory()->create();
        app(NotificationsPush::class)->abonner($pg, $this->abonnement());

        config(['webpush.vapid.public_key' => null, 'webpush.vapid.private_key' => null]);

        $this->assertSame(['database'], $pg->canauxDeNotification());
        $this->actingAs($pg)->get('/settings/compte')->assertOk()->assertDontSee('data-test="notifications-push"', false);
    }

    public function test_le_pg_active_puis_coupe_le_push_depuis_mon_compte(): void
    {
        $this->brancherLePush();
        $pg = Pg::factory()->create();

        $this->actingAs($pg)->get('/settings/compte')->assertSee('data-test="notifications-push"', false)
            ->assertSee('Recevoir les notifications sur cet appareil');

        Livewire::actingAs($pg)->test(MonCompte::class)->call('abonnerPush', $this->abonnement());
        $this->assertSame(1, $pg->pushSubscriptions()->count());

        // Le même appareil qui se réabonne ne fait pas de doublon.
        Livewire::actingAs($pg)->test(MonCompte::class)->call('abonnerPush', $this->abonnement());
        $this->assertSame(1, $pg->pushSubscriptions()->count());

        Livewire::actingAs($pg)->test(MonCompte::class)->call('desabonnerPush', self::ADRESSE);
        $this->assertSame(0, $pg->pushSubscriptions()->count());
    }

    public function test_une_adresse_douteuse_est_refusee(): void
    {
        $this->brancherLePush();
        $pg = Pg::factory()->create();

        foreach (['http://fcm.googleapis.com/x', 'javascript:alert(1)', 'https://'.str_repeat('a', 1100), ''] as $adresse) {
            Livewire::actingAs($pg)->test(MonCompte::class)
                ->call('abonnerPush', $this->abonnement($adresse))
                ->assertSet('erreurPush', 'Ce navigateur a donné une adresse de notification invalide.');
        }
        Livewire::actingAs($pg)->test(MonCompte::class)
            ->call('abonnerPush', ['endpoint' => self::ADRESSE, 'keys' => ['p256dh' => '', 'auth' => 'x']])
            ->assertSet('erreurPush', 'Ce navigateur a donné des clés de notification invalides.');

        $this->assertSame(0, $pg->pushSubscriptions()->count());
    }

    public function test_on_ne_coupe_pas_l_appareil_d_un_autre(): void
    {
        $this->brancherLePush();
        $autre = Pg::factory()->create();
        app(NotificationsPush::class)->abonner($autre, $this->abonnement());

        Livewire::actingAs(Pg::factory()->create())->test(MonCompte::class)->call('desabonnerPush', self::ADRESSE);

        $this->assertSame(1, $autre->pushSubscriptions()->count());
    }

    public function test_le_message_pousse_reprend_le_bandeau(): void
    {
        $pg = Pg::factory()->create();
        $message = (new ReservationNotification('Amphi confirmé', 'Ta réservation est confirmée.'))->toWebPush($pg)->toArray();

        $this->assertSame('Amphi confirmé', $message['title']);
        $this->assertSame('Ta réservation est confirmée.', $message['body']);
        $this->assertSame('/icones/icone-192.png', $message['icon']);
        $this->assertArrayHasKey('url', $message['data']);
    }

    public function test_toute_notification_du_pg_peut_partir_en_push(): void
    {
        $oublis = [];
        foreach (File::allFiles(app_path('Domaines')) as $fichier) {
            $code = $fichier->getContents();
            if (str_contains($code, 'canauxDeNotification(') && str_contains($code, 'extends Notification') && ! str_contains($code, 'EnvoiParPush')) {
                $oublis[] = $fichier->getRelativePathname();
            }
        }

        $this->assertSame([], $oublis, 'Ajouter « use EnvoiParPush; » à ces notifications.');
        $this->assertTrue(in_array(EnvoiParPush::class, class_uses(ReservationNotification::class), true));
    }

    public function test_rgpd_export_et_anonymisation(): void
    {
        $this->brancherLePush();
        $pg = Pg::factory()->create();
        app(NotificationsPush::class)->abonner($pg, $this->abonnement());

        $export = app(ExportDonnees::class)->pour($pg);
        $this->assertSame('fcm.googleapis.com', $export['appareils_notifications_push'][0]['service']);
        $this->assertStringNotContainsString('jeton-appareil', json_encode($export));

        app(DonneesPersonnelles::class)->anonymiser($pg, $this->adminIresam()->id);
        $this->assertSame(0, $pg->pushSubscriptions()->count());
    }

    public function test_le_service_worker_affiche_et_ouvre_les_notifications(): void
    {
        $sw = File::get(public_path('sw.js'));

        $this->assertStringContainsString("addEventListener('push'", $sw);
        $this->assertStringContainsString("addEventListener('notificationclick'", $sw);
        // Toucher une notification n'ouvre jamais un autre site.
        $this->assertStringContainsString('adresse.origin !== self.location.origin', $sw);
    }

    public function test_une_adresse_qui_n_est_pas_celle_d_un_navigateur_est_refusee(): void
    {
        $this->brancherLePush();
        $pg = Pg::factory()->create();

        foreach (['https://intranet.example.test/x', 'https://127.0.0.1/x', 'https://fcm.googleapis.com.example.test/x', 'https://fcm.googleapis.com@example.test/x', 'https://fcm.googleapis.com:8443/x', 'https://example.test\\@fcm.googleapis.com/x'] as $adresse) {
            try {
                app(NotificationsPush::class)->abonner($pg, $this->abonnement($adresse));
                $this->fail("Adresse acceptée : $adresse");
            } catch (AbonnementRefuse) {
                $this->assertSame(0, $pg->pushSubscriptions()->count());
            }
        }

        foreach (['https://updates.push.services.mozilla.com/wpush/v2/abc', 'https://web.push.apple.com/QGx', 'https://wns2-par02p.notify.windows.com/w/?token=BQYAAAB%2b'] as $adresse) {
            app(NotificationsPush::class)->abonner($pg, $this->abonnement($adresse));
        }

        $this->assertSame(3, $pg->pushSubscriptions()->count());
    }
}
