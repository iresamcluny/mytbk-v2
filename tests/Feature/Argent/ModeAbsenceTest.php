<?php

namespace Tests\Feature\Argent;

use App\Domaines\Annuaire\GestionComptes;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Exceptions\CompteEnAbsence;
use App\Domaines\Argent\Exceptions\OperationRefusee;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Historique\Historique;
use App\Livewire\Mytbk\MonCompte;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Mode absence : le PG bloque lui-même les débits de son compte 1 (Asso) et
 * de son compte 2 (MP), séparément, puis les débloque lui-même.
 */
class ModeAbsenceTest extends TestCase
{
    use RefreshDatabase;

    private Journal $journal;

    private Pg $pg;

    protected function setUp(): void
    {
        parent::setUp();
        $this->journal = app(Journal::class);
        $this->pg = Pg::factory()->create();
        $this->journal->ouvrirCompte(Entite::Asso, $this->pg->id);
        $this->journal->ouvrirCompte(Entite::Mp, $this->pg->id);
        $this->journal->enregistrer(new NouvelleEcriture(Entite::Asso, $this->pg->id, TypeMouvement::RechargeCb, 2000, Canal::Prestataire));
        $this->journal->enregistrer(new NouvelleEcriture(Entite::Mp, $this->pg->id, TypeMouvement::ApproEspeces, 2000, Canal::Caisse));
    }

    private function conso(Entite $entite, int $montant = -250): void
    {
        $this->journal->enregistrer(new NouvelleEcriture($entite, $this->pg->id, TypeMouvement::Conso, $montant, Canal::Caisse));
    }

    public function test_en_mode_absence_une_conso_est_refusee_et_le_solde_ne_bouge_pas(): void
    {
        app(GestionComptes::class)->changerModeAbsence($this->pg, Entite::Asso, true);

        try {
            $this->conso(Entite::Asso);
            $this->fail('La conso aurait dû être refusée.');
        } catch (CompteEnAbsence) {
        }

        $this->assertSame(2000, $this->journal->solde(Entite::Asso, $this->pg->id));
    }

    public function test_les_deux_comptes_se_bloquent_separement(): void
    {
        app(GestionComptes::class)->changerModeAbsence($this->pg, Entite::Mp, true);

        $this->conso(Entite::Asso); // le compte 1 reste débitable
        $this->assertSame(1750, $this->journal->solde(Entite::Asso, $this->pg->id));

        $this->expectException(CompteEnAbsence::class);
        $this->conso(Entite::Mp);
    }

    public function test_apres_deblocage_les_debits_repassent(): void
    {
        $comptes = app(GestionComptes::class);
        $comptes->changerModeAbsence($this->pg, Entite::Mp, true);
        $comptes->changerModeAbsence($this->pg, Entite::Mp, false);

        $this->conso(Entite::Mp);

        $this->assertSame(1750, $this->journal->solde(Entite::Mp, $this->pg->id));
        $this->assertFalse($this->journal->enModeAbsence(Entite::Mp, $this->pg->id));
    }

    public function test_les_credits_et_les_annulations_passent_toujours(): void
    {
        $this->conso(Entite::Asso);
        $conso = Mouvement::de(Entite::Asso)->where('type', TypeMouvement::Conso)->firstOrFail();
        app(GestionComptes::class)->changerModeAbsence($this->pg, Entite::Asso, true);

        $this->journal->enregistrer(new NouvelleEcriture(Entite::Asso, $this->pg->id, TypeMouvement::RechargeCb, 1000, Canal::Prestataire));
        $this->journal->annuler($conso, Canal::Tresorerie, null, 'Erreur de bar');

        $this->assertSame(3000, $this->journal->solde(Entite::Asso, $this->pg->id));
    }

    public function test_un_envoi_vers_un_autre_pg_est_refuse(): void
    {
        app(GestionComptes::class)->changerModeAbsence($this->pg, Entite::Asso, true);

        $this->expectException(CompteEnAbsence::class);
        $this->journal->enregistrer(new NouvelleEcriture(Entite::Asso, $this->pg->id, TypeMouvement::Envoi, -500, Canal::Mytbk));
    }

    public function test_chaque_changement_est_note_dans_l_historique_une_seule_fois(): void
    {
        $comptes = app(GestionComptes::class);
        $comptes->changerModeAbsence($this->pg, Entite::Mp, true);
        $comptes->changerModeAbsence($this->pg, Entite::Mp, true); // déjà actif : rien de nouveau
        $comptes->changerModeAbsence($this->pg, Entite::Mp, false);

        $lignes = Historique::de($this->pg)->where('action', 'compte.mode_absence')->reorder('id')->get();
        $this->assertCount(2, $lignes);
        $this->assertSame(['entite' => 'MP', 'actif' => true], $lignes[0]->details);
        $this->assertSame($this->pg->id, $lignes[0]->auteur_pg_id);
        $this->assertSame(['entite' => 'MP', 'actif' => false], $lignes[1]->details);
    }

    public function test_pas_de_mode_absence_sans_compte(): void
    {
        $sansMp = Pg::factory()->create();
        $this->journal->ouvrirCompte(Entite::Asso, $sansMp->id);

        $this->expectException(OperationRefusee::class);
        app(GestionComptes::class)->changerModeAbsence($sansMp, Entite::Mp, true);
    }

    public function test_le_pg_bloque_et_debloque_lui_meme_depuis_mon_compte(): void
    {
        Livewire::actingAs($this->pg)->test(MonCompte::class)
            ->assertSee('Mode absence')
            ->call('changerModeAbsence', Entite::Mp->value, true)
            ->assertSee('Débits bloqués');

        $this->assertTrue($this->journal->enModeAbsence(Entite::Mp, $this->pg->id));
        $this->assertFalse($this->journal->enModeAbsence(Entite::Asso, $this->pg->id));

        Livewire::actingAs($this->pg)->test(MonCompte::class)->call('changerModeAbsence', Entite::Mp->value, false);

        $this->assertFalse($this->journal->enModeAbsence(Entite::Mp, $this->pg->id));
    }

    public function test_l_accueil_signale_le_mode_absence(): void
    {
        app(GestionComptes::class)->changerModeAbsence($this->pg, Entite::Asso, true);

        $this->actingAs($this->pg)->get('/accueil')
            ->assertOk()
            ->assertSee('Mode absence')
            ->assertSee('Tes débits sont bloqués');
    }
}
