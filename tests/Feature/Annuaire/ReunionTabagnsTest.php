<?php

namespace Tests\Feature\Annuaire;

use App\Domaines\Annuaire\GestionComptes;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Annuaire\ReunionTabagns;
use App\Domaines\Historique\Historique;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class ReunionTabagnsTest extends TestCase
{
    use RefreshDatabase;

    private function pg(string $tbk, string $fams, string $promo = '224', string $buque = 'Exemple'): Pg
    {
        return Pg::factory()->create(['tbk' => $tbk, 'fams' => $fams, 'promo' => $promo, 'buque' => $buque]);
    }

    public function test_l_essai_a_blanc_ne_change_rien(): void
    {
        $kin = $this->pg('KIN', '12');

        $this->artisan('mytbk:reunir-tabagns', ['ancien' => 'KIN', 'nouveau' => 'Ai'])->assertSuccessful();

        $this->assertSame('KIN', $kin->fresh()->tbk);
    }

    public function test_reunir_puis_revenir_en_arriere(): void
    {
        $kin = $this->pg('KIN', '12');
        $kinMinuscule = $this->pg('Kin', '13');
        $ai = $this->pg('Ai', '14');
        $cluny = $this->pg('Cl', '12');

        $this->artisan('mytbk:reunir-tabagns', ['ancien' => 'KIN', 'nouveau' => 'Ai', '--confirmer' => true])->assertSuccessful();

        $this->assertSame(['Ai', 'Ai', 'Ai', 'Cl'], array_map(fn (Pg $pg) => $pg->fresh()->tbk, [$kin, $kinMinuscule, $ai, $cluny]));
        $this->assertSame(['avant' => 'KIN', 'apres' => 'Ai'], Historique::de($kin)->where('action', 'compte.tabagns_change')->first()->details);

        $this->artisan('mytbk:reunir-tabagns', ['ancien' => 'KIN', 'nouveau' => 'Ai', '--separer' => true, '--confirmer' => true])->assertSuccessful();

        $this->assertSame(['KIN', 'Kin', 'Ai', 'Cl'], array_map(fn (Pg $pg) => $pg->fresh()->tbk, [$kin, $kinMinuscule, $ai, $cluny]));
    }

    public function test_un_conflit_bloque_la_reunion_sauf_accord_explicite(): void
    {
        $kin = $this->pg('KIN', '12-34', '224', 'Loupette');
        $this->pg('Ai', '12 - 34', '224', 'loupette');
        $this->pg('KIN', '50', '223');
        $this->pg('Ai', '50', '224');

        $reunion = app(ReunionTabagns::class);
        $conflits = $reunion->conflits('KIN', 'Ai');
        $this->assertCount(1, $conflits);
        $this->assertTrue($conflits[0]['meme_buque']);

        $this->artisan('mytbk:reunir-tabagns', ['ancien' => 'KIN', 'nouveau' => 'Ai', '--confirmer' => true])->assertFailed();
        $this->assertSame('KIN', $kin->fresh()->tbk);

        $this->assertSame(2, $reunion->reunir('KIN', 'Ai', malgreLesConflits: true));
        $this->assertSame('Ai', $kin->fresh()->tbk);
    }

    public function test_un_tabagns_ne_se_reunit_pas_avec_lui_meme(): void
    {
        $this->expectException(RuntimeException::class);
        app(ReunionTabagns::class)->reunir('Ai', 'ai');
    }

    public function test_un_nouveau_compte_kin_est_range_dans_ai(): void
    {
        $this->assertSame('Ai', ReunionTabagns::nomActuel(' kin '));
        $this->assertSame('Cl', ReunionTabagns::nomActuel('Cl'));
        $this->assertNull(ReunionTabagns::nomActuel(''));

        $pg = app(GestionComptes::class)->creerCompte(
            ['prenom' => 'Camille', 'nom' => 'Exemple', 'email' => 'camille@example.test', 'tbk' => 'KIN'], [], null, false,
        );
        $this->assertSame('Ai', $pg->tbk);
    }
}
