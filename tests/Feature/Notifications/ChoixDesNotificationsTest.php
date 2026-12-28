<?php

namespace Tests\Feature\Notifications;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Notifications\Avis;
use App\Domaines\Notifications\TypeNotification;
use App\Domaines\Rgpd\DonneesPersonnelles;
use App\Domaines\Rgpd\ExportDonnees;
use App\Livewire\Mytbk\MonCompte;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\TestCase;

/** Chaque PG choisit, famille par famille, les notifications qu'il reçoit (Mon compte). */
class ChoixDesNotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_par_defaut_tout_est_recu(): void
    {
        $pg = Pg::factory()->create();

        foreach (TypeNotification::cases() as $type) {
            // « Chaque buquage » est la seule famille éteinte tant qu'on ne la demande pas.
            $this->assertSame($type === TypeNotification::Buquage ? [] : ['database'], $pg->canauxDeNotification($type), $type->value);
        }
    }

    public function test_une_famille_coupee_ne_part_nulle_part(): void
    {
        $pg = Pg::factory()->create(['email' => 'a@example.test', 'notifications_mail' => true, 'notifications_coupees' => ['sondage']]);

        $this->assertSame([], $pg->canauxDeNotification(TypeNotification::Sondage));
        $this->assertSame(['database', 'mail'], $pg->canauxDeNotification(TypeNotification::Recharge));

        $pg->notify(new Avis(TypeNotification::Sondage, 'Nouveau sondage', 'x'));
        $pg->notify(new Avis(TypeNotification::Recharge, 'Compte rechargé', 'y'));
        $this->assertSame(['Compte rechargé'], $pg->notifications()->pluck('data')->pluck('titre')->all());
    }

    public function test_le_pg_coche_et_decoche_dans_mon_compte(): void
    {
        $pg = Pg::factory()->create();

        $this->actingAs($pg)->get('/settings/compte')->assertOk()
            ->assertSee('Ce que je veux recevoir')
            ->assertSee('Envois reçus')
            ->assertSee('Ta commande est prête.');

        $actives = array_values(array_diff(array_map(fn ($t) => $t->value, TypeNotification::cases()), ['sondage', 'commande']));
        Livewire::actingAs($pg)->test(MonCompte::class)
            ->assertCount('notificationsActives', count(TypeNotification::cases()) - 1)
            ->set('notificationsActives', $actives)
            ->call('enregistrerNotifications');

        $this->assertEqualsCanonicalizing(['sondage', 'commande'], $pg->fresh()->notifications_coupees);

        // Tout recocher : plus rien de coupé.
        Livewire::actingAs($pg->fresh())->test(MonCompte::class)
            ->assertCount('notificationsActives', count(TypeNotification::cases()) - 2)
            ->set('notificationsActives', array_map(fn ($t) => $t->value, TypeNotification::cases()))
            ->call('enregistrerNotifications');
        $this->assertNull($pg->fresh()->notifications_coupees);
    }

    public function test_toute_notification_du_pg_dit_sa_famille(): void
    {
        $oublis = [];
        foreach (File::allFiles(app_path('Domaines')) as $fichier) {
            if (str_contains($fichier->getContents(), '->canauxDeNotification()')) {
                $oublis[] = $fichier->getRelativePathname();
            }
        }

        $this->assertSame([], $oublis, 'Passer la famille : canauxDeNotification(TypeNotification::…).');
    }

    public function test_le_choix_est_dans_l_export_et_efface_a_l_anonymisation(): void
    {
        $pg = Pg::factory()->create(['notifications_coupees' => ['amphi']]);

        $this->assertSame(['amphi'], app(ExportDonnees::class)->pour($pg)['compte']['notifications_coupees']);

        app(DonneesPersonnelles::class)->anonymiser($pg, $this->adminIresam()->id);
        $this->assertNull($pg->fresh()->notifications_coupees);
    }
}
