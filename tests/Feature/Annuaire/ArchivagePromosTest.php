<?php

namespace Tests\Feature\Annuaire;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Droits\Permission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Archiver les anciennes prom's sans couper l'accès de quelqu'un qui tient un rôle, et pouvoir revenir en arrière. */
class ArchivagePromosTest extends TestCase
{
    use RefreshDatabase;

    private function pg(?string $tbk, ?string $promo, EtatCompte $etat = EtatCompte::Actif): Pg
    {
        return Pg::factory()->create(['tbk' => $tbk, 'promo' => $promo, 'etat' => $etat]);
    }

    /** @param list<Pg> $pgs */
    private function etats(array $pgs): array
    {
        return array_map(fn (Pg $pg) => $pg->fresh()->etat->value, $pgs);
    }

    public function test_archive_les_autres_proms_puis_revient_en_arriere(): void
    {
        $garde = $this->pg('Cl', '225');
        $gardeMajuscules = $this->pg('CL', '226');
        $ancien = $this->pg('Cl', '223');
        $autreCampus = $this->pg('Ai', '225');
        $tresorier = $this->pg('Cl', '222');
        $this->donnerRole($tresorier, [Permission::Tresorerie]);
        $boquetteSansDroit = $this->pg('Cl', '221');
        $this->donnerRole($boquetteSansDroit, []);
        $service = $this->pg(null, null);
        $dejaArchive = $this->pg('Cl', '200', EtatCompte::Archive);
        $tous = [$garde, $gardeMajuscules, $ancien, $autreCampus, $tresorier, $boquetteSansDroit, $service, $dejaArchive];
        $avant = $this->etats($tous);

        $journal = app(Journal::class);
        $journal->ouvrirCompte(Entite::Asso, $ancien->id);
        $journal->enregistrer(new NouvelleEcriture(Entite::Asso, $ancien->id, TypeMouvement::RechargeCb, 1234, Canal::Prestataire));

        $this->artisan('mytbk:archiver-promos', ['gardees' => ['224 CL', 'Cl225', 'cl226']])
            ->expectsOutputToContain('3 compte(s) à archiver')
            ->expectsOutputToContain('12,34')
            ->expectsOutputToContain('Essai à blanc')->assertSuccessful();
        $this->assertSame($avant, $this->etats($tous));

        $this->artisan('mytbk:archiver-promos', ['gardees' => ['Cl224', 'Cl225', 'Cl226'], '--confirmer' => true])->assertSuccessful();
        $this->assertSame(['actif', 'actif', 'archive', 'archive', 'actif', 'archive', 'actif', 'archive'], $this->etats($tous));
        $this->assertSame(1234, $journal->solde(Entite::Asso, $ancien->id));

        $this->artisan('mytbk:archiver-promos', ['--annuler' => true, '--confirmer' => true])->assertSuccessful();
        $this->assertSame($avant, $this->etats($tous));
    }

    public function test_une_faute_de_frappe_n_archive_personne(): void
    {
        $pg = $this->pg('Cl', '225');

        foreach ([['Cl25'], ['225'], []] as $gardees) {
            $this->artisan('mytbk:archiver-promos', ['gardees' => $gardees, '--confirmer' => true])->assertFailed();
        }

        $this->assertSame(EtatCompte::Actif, $pg->fresh()->etat);
    }
}
