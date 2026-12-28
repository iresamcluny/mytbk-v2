<?php

namespace Tests\Feature\Amphis;

use App\Domaines\Amphis\AmphiRefuse;
use App\Domaines\Annuaire\Pg;
use App\Livewire\Amphis\Calendrier;
use App\Livewire\Amphis\GestionPlage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/** Une plage d'amphi réservée à certains PG, et la notification au choix. */
class CiblageAmphisTest extends TestCase
{
    use AvecAmphis, RefreshDatabase;

    private Pg $vise;

    private Pg $autre;

    protected function setUp(): void
    {
        parent::setUp();
        $this->decorAmphis();
        $this->vise = Pg::factory()->create(['promo' => 199]);
        $this->autre = Pg::factory()->create(['promo' => 224]);
    }

    private function cibler(): void
    {
        $this->amphis->cibler($this->gestionnaire, $this->plage, false, [['type' => 'promo', 'valeur' => '199']]);
    }

    public function test_seuls_les_vises_voient_et_reservent_la_plage(): void
    {
        $this->cibler();
        $lundi = Carbon::parse('2026-12-13 23:00:00');

        $this->assertCount(1, $this->amphis->plagesDeLaSemaine($lundi, null, $this->vise));
        $this->assertCount(0, $this->amphis->plagesDeLaSemaine($lundi, null, $this->autre));
        $this->assertCount(1, $this->amphis->plagesDeLaSemaine($lundi, null, $this->gestionnaire));

        $this->reserver($this->vise);
        $this->expectException(AmphiRefuse::class);
        $this->reserver($this->autre, 30);
    }

    public function test_une_reservation_deja_faite_reste_visible(): void
    {
        $this->reserver($this->autre);
        $this->cibler();

        $this->assertTrue($this->amphis->peutVoirPlage($this->plage->fresh(), $this->autre));
    }

    public function test_le_calendrier_n_ouvre_pas_la_plage_d_un_autre(): void
    {
        $this->cibler();

        Livewire::actingAs($this->autre)->test(Calendrier::class)
            ->assertDontSee('Soutenances')
            ->call('choisir', $this->plage->id)
            ->assertForbidden();
    }

    public function test_prevenir_une_seule_fois_les_vises(): void
    {
        $this->cibler();

        $this->assertSame(1, $this->amphis->prevenirLesVises($this->gestionnaire, $this->plage));
        $this->assertSame(1, $this->vise->notifications()->count());
        $this->assertSame(0, $this->autre->notifications()->count());

        $this->expectException(AmphiRefuse::class);
        $this->amphis->prevenirLesVises($this->gestionnaire, $this->plage);
    }

    public function test_le_gestionnaire_change_le_public_depuis_la_plage(): void
    {
        Livewire::actingAs($this->gestionnaire)->test(GestionPlage::class, ['plage' => $this->plage])
            ->assertSee('Tout le monde')
            ->set('changerLePublic', true)
            ->set('public', 'cibles')
            ->set('promos', ['199'])
            ->call('enregistrerLePublic')
            ->assertSee('promo 199');

        $this->assertFalse($this->plage->fresh()->tous_les_pg);
    }
}
