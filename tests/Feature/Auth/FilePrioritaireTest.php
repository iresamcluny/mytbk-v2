<?php

namespace Tests\Feature\Auth;

use App\Domaines\Annuaire\BienvenueNotification;
use App\Domaines\Annuaire\Pg;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** « Mot de passe oublié » ne fait pas la queue derrière les mails de toute une prom's. */
class FilePrioritaireTest extends TestCase
{
    use RefreshDatabase;

    public function test_le_mot_de_passe_oublie_passe_devant_les_envois_de_masse(): void
    {
        config(['queue.default' => 'database']);
        $pg = Pg::factory()->create(['email' => 'presse@example.test']);
        $pg->notify(new BienvenueNotification);
        $pg->sendPasswordResetNotification('jeton');

        $this->assertSame(['default', 'prioritaire'], DB::table('jobs')->orderBy('id')->pluck('queue')->all());
        $this->assertStringContainsString('--queue=prioritaire,default', file_get_contents(base_path('deploiement/mytbk-file.service')));
        // Filet : même un worker resté sur l'ancienne commande n'empêche pas ces mails de partir.
        $this->artisan('schedule:list')->expectsOutputToContain('--queue=prioritaire')->assertSuccessful();
    }
}
