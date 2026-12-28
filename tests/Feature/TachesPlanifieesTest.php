<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

/** Les tâches de `routes/console.php`. */
class TachesPlanifieesTest extends TestCase
{
    public function test_un_verrou_oublie_ne_bloque_pas_une_tache_toute_la_journee(): void
    {
        $verrouillees = collect(app(Schedule::class)->events())->filter(fn (Event $e) => $e->withoutOverlapping);

        $this->assertNotEmpty($verrouillees);
        foreach ($verrouillees as $tache) {
            $this->assertLessThanOrEqual(30, $tache->expiresAt, $tache->command.' : donner une durée à withoutOverlapping().');
        }
    }

    public function test_les_envois_rates_de_la_file_sont_effaces_chaque_nuit(): void
    {
        $purge = collect(app(Schedule::class)->events())->first(fn (Event $e) => str_contains((string) $e->command, 'queue:prune-failed'));

        $this->assertNotNull($purge);
        $this->assertStringContainsString('--hours=720', $purge->command);
        $this->assertSame('35 3 * * *', $purge->expression);
    }
}
