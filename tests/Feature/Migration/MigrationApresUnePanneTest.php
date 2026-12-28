<?php

namespace Tests\Feature\Migration;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Migration\MigrationBuqueur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

/**
 * La migration enregistre la base MP puis la base principale. Si le serveur
 * tombe entre les deux, la base MP garde des reports à nouveau sans PG :
 * une relance ne doit pas les doubler. (N'a pas besoin de l'ancienne base :
 * le refus vient avant toute lecture.)
 */
class MigrationApresUnePanneTest extends TestCase
{
    use RefreshDatabase;

    public function test_une_relance_est_refusee_s_il_reste_des_reports_d_une_migration_coupee(): void
    {
        $journal = app(Journal::class);
        $pg = Pg::factory()->create();
        $journal->ouvrirCompte(Entite::Mp, $pg->id);
        $journal->enregistrer(new NouvelleEcriture(Entite::Mp, $pg->id, TypeMouvement::ReportANouveau, 320, Canal::Migration, motif: 'Solde repris de l’ancien Buqueur'));

        try {
            app(MigrationBuqueur::class)->executer(essai: false);
            $message = '';
        } catch (RuntimeException $erreur) {
            $message = $erreur->getMessage();
        }

        $this->assertStringContainsString('arrêtée au milieu', $message);
        $this->assertStringContainsString(Entite::Mp->libelle(), $message);
        $this->assertSame(320, $journal->solde(Entite::Mp, $pg->id));
    }
}
