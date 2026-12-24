<?php

namespace Tests\Feature\Droits;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Permission as P;
use App\Domaines\Reglages\Reglages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/**
 * Droits et réglages sont gardés en mémoire le temps d'une requête : jamais un
 * droit périmé, jamais une requête par vérification.
 */
class DroitsEnMemoireTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_droit_donne_ou_retire_vaut_tout_de_suite(): void
    {
        $pg = Pg::factory()->create();
        $this->assertFalse($pg->aLaPermission(P::Buquer));

        $role = $this->donnerRole($pg, [P::Buquer]);
        $this->assertTrue($pg->aLaPermission(P::Buquer));

        $niveau = $role->niveaux()->firstOrFail();
        $niveau->update(['permissions' => []]);
        $this->assertFalse($pg->aLaPermission(P::Buquer));

        $niveau->update(['permissions' => [P::Buquer->value]]);
        $this->assertTrue($pg->aLaPermission(P::Buquer));

        MembreRole::where('pg_id', $pg->id)->firstOrFail()->delete();
        $this->assertFalse($pg->aLaPermission(P::Buquer));
    }

    public function test_une_transaction_annulee_ne_laisse_pas_de_droit(): void
    {
        $pg = Pg::factory()->create();

        try {
            DB::transaction(function () use ($pg) {
                $this->donnerRole($pg, [P::Buquer]);
                $this->assertTrue($pg->aLaPermission(P::Buquer));

                throw new RuntimeException('annulé');
            });
        } catch (RuntimeException) {
        }

        $this->assertFalse($pg->aLaPermission(P::Buquer));
    }

    public function test_dix_verifications_ne_lisent_la_base_qu_une_fois(): void
    {
        $pg = Pg::factory()->create();
        $this->donnerRole($pg, [P::Buquer]);
        DB::enableQueryLog();

        for ($i = 0; $i < 10; $i++) {
            $pg->aLaPermission(P::Buquer);
            Reglages::valeur('pin.longueur');
            Reglages::valeur('caisse.clients_recents_minutes');
        }

        $requetes = array_column(DB::getQueryLog(), 'query');
        $this->assertCount(1, array_filter($requetes, fn (string $q) => str_contains($q, 'membres_role')));
        $this->assertLessThanOrEqual(1, count(array_filter($requetes, fn (string $q) => str_contains($q, 'reglages'))));
    }

    public function test_un_reglage_change_est_relu_tout_de_suite(): void
    {
        $avant = (int) Reglages::valeur('pin.longueur');
        $apres = $avant === 3 ? 4 : 3;

        Reglages::definir('pin.longueur', $apres, null);

        $this->assertSame($apres, Reglages::valeur('pin.longueur'));
    }
}
