<?php

namespace Tests\Feature\Sondages;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Sondages\ParticipationSondage;
use App\Domaines\Sondages\Sondage;
use App\Domaines\Sondages\Sondages;
use App\Domaines\Sondages\StatutSondage;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Les fausses données de démo des sondages : de quoi tout essayer sur le site de test. */
class FausseDonneesTest extends TestCase
{
    use RefreshDatabase;

    public function test_le_seeder_prepare_des_sondages_a_tous_les_etats_et_deux_comptes_de_demo(): void
    {
        $this->seed(DatabaseSeeder::class);
        $sondages = app(Sondages::class);

        $bureau = Pg::where('email', 'bureau@example.test')->firstOrFail();
        $com = Pg::where('email', 'com@example.test')->firstOrFail();
        $this->assertTrue($sondages->peutCreer($bureau) && $sondages->peutPublier($bureau));
        $this->assertTrue($sondages->peutCreer($com));
        $this->assertFalse($sondages->peutPublier($com));

        $parStatut = Sondage::all()->countBy(fn (Sondage $s) => $s->statut->value);
        $this->assertSame(3, $parStatut[StatutSondage::Publie->value]);
        foreach ([StatutSondage::Propose, StatutSondage::Refuse, StatutSondage::Brouillon, StatutSondage::Annule] as $statut) {
            $this->assertSame(1, $parStatut[$statut->value], $statut->value);
        }

        // Le sondage obligatoire clos bloque ceux qui n'ont pas voté, et seulement eux.
        $clos = Sondage::where('titre', 'Faut-il changer les horaires du bar ?')->firstOrFail();
        $votants = ParticipationSondage::where('sondage_id', $clos->id)->pluck('pg_id');
        $this->assertCount(110, $votants);
        $absent = Pg::whereNotIn('id', $votants)->where('email', 'like', '%@example.test')->whereNull('expire_le')->firstOrFail();
        $this->assertSame($clos->id, $sondages->bloquantPour($absent)?->id);
        $this->assertNull($sondages->bloquantPour(Pg::findOrFail($votants->first())));
    }
}
