<?php

namespace Tests\Feature\Notifications;

use App\Domaines\Amphis\Amphi;
use App\Domaines\Amphis\Amphis;
use App\Domaines\Annonces\Annonce;
use App\Domaines\Annonces\Annonces;
use App\Domaines\Annonces\StatutAnnonce;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Droits\Permission;
use App\Domaines\Notifications\EnvoyerAvis;
use App\Domaines\Sondages\Sondage;
use App\Domaines\Sondages\Sondages;
use App\Domaines\Sondages\StatutSondage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** Un avis à des milliers de PG : la page ne met que quelques lots dans la file. */
class EnvoyerAvisTest extends TestCase
{
    use RefreshDatabase;

    public function test_publier_un_sondage_ne_prepare_pas_un_avis_par_pg_dans_la_page(): void
    {
        $publieur = Pg::factory()->create();
        $this->donnerRole($publieur, [Permission::PublierSondage]);
        Pg::factory()->count(250)->create(['created_at' => now()->subMonth()]);
        $sondage = Sondage::factory()->publie()->create(['statut' => StatutSondage::Propose, 'createur_pg_id' => $publieur->id]);

        Queue::fake();
        app(Sondages::class)->publier($sondage, $publieur);

        Queue::assertPushed(EnvoyerAvis::class, 2);
        Queue::assertNotPushed(SendQueuedNotifications::class);

        // Ensemble, les lots couvrent chaque PG une seule fois.
        $ids = Queue::pushed(EnvoyerAvis::class)->flatMap(fn (EnvoyerAvis $lot) => $lot->pgIds);
        $this->assertSame(Pg::count(), $ids->count());
        $this->assertSame(Pg::count(), $ids->unique()->count());
    }

    public function test_chaque_pg_recoit_l_avis_une_fois(): void
    {
        $publieur = Pg::factory()->create();
        $this->donnerRole($publieur, [Permission::PublierSondage]);
        Pg::factory()->count(5)->create(['created_at' => now()->subMonth()]);
        $sondage = Sondage::factory()->publie()->create(['statut' => StatutSondage::Propose, 'createur_pg_id' => $publieur->id]);

        app(Sondages::class)->publier($sondage, $publieur);

        $this->assertSame(6, DB::table('notifications')->count());
        $this->assertSame(6, DB::table('notifications')->distinct()->count('notifiable_id'));
    }

    public function test_une_annonce_et_une_plage_d_amphi_partent_aussi_par_lots(): void
    {
        $admin = $this->adminIresam();
        Pg::factory()->count(250)->create();
        $annonce = Annonce::create(['titre' => 'Gala', 'importante' => false, 'notifier' => true, 'statut' => StatutAnnonce::Brouillon, 'auteur_pg_id' => $admin->id]);
        $amphi = Amphi::create(['nom' => 'Amphi A', 'actif' => true]);
        $plage = app(Amphis::class)->ouvrirPlage($admin, $amphi, now()->addDay(), now()->addDay()->addHours(2));

        Queue::fake();
        app(Annonces::class)->publier($annonce, $admin);
        $nombre = app(Amphis::class)->prevenirLesVises($admin, $plage);

        $this->assertSame(Pg::count(), $nombre);
        Queue::assertPushed(EnvoyerAvis::class, 4);
        Queue::assertNotPushed(SendQueuedNotifications::class);
    }
}
