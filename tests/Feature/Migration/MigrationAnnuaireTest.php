<?php

namespace Tests\Feature\Migration;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Droits\Role;
use App\Domaines\Migration\MigrationAnnuaire;
use App\Domaines\Migration\RapportMigration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

/**
 * Reprise de l'annuaire de l'ancien MyTBK (boquettes → rôles sans droit,
 * boul'ss → niveaux). Données entièrement fictives.
 */
class MigrationAnnuaireTest extends TestCase
{
    use RefreshDatabase;

    private function pgRepris(string $buque, string $fams, int $ancienId, array $plus = []): Pg
    {
        return Pg::factory()->create(array_merge(['buque' => $buque, 'fams' => $fams, 'ancien_id' => $ancienId, 'prenom' => '', 'nom' => '', 'telephone' => null], $plus));
    }

    private function annuaireJson(): string
    {
        return json_encode([
            [
                'nom' => 'Boquette test',
                'description' => 'Cette fiche regroupe 3 contacts renseignés pour la boquette Boquette test.',
                'membres' => [
                    ['buque' => 'Chacal', 'fams' => '12', 'nom' => 'Camille DUPONT MARTIN', 'bouls' => 'Zident', 'telephone' => '06 12 34 56 78'],
                    ['buque' => 'PINPIN', 'fams' => '34-56', 'nom' => 'Dominique EXEMPLE', 'bouls' => 'Motiv’ss', 'telephone' => 'pas un numéro'],
                    ['buque' => 'Inconnu', 'fams' => '99', 'nom' => 'Personne NULLE', 'bouls' => 'Motiv’ss', 'telephone' => ''],
                ],
            ],
            [
                'nom' => 'Autre boquette',
                'description' => 'Le vrai texte de présentation.',
                'membres' => [
                    ['buque' => 'chacal', 'fams' => '12', 'nom' => 'Camille DUPONT MARTIN', 'bouls' => 'Motiv’ss', 'telephone' => ''],
                ],
            ],
        ], JSON_UNESCAPED_UNICODE);
    }

    private function reprendre(string $contenu): RapportMigration
    {
        $rapport = new RapportMigration;
        $migration = app(MigrationAnnuaire::class);
        $migration->reprendre($migration->lire($contenu), $rapport, null);

        return $rapport;
    }

    public function test_une_boquette_devient_un_role_sans_droit_et_un_bouls_un_niveau(): void
    {
        $chacal = $this->pgRepris('Chacal', '12', 1);
        $pinpin = $this->pgRepris('Pinpin', '34-56', 2);

        $rapport = $this->reprendre($this->annuaireJson());

        $role = Role::where('nom', 'Boquette test')->firstOrFail();
        $this->assertSame([], $role->permissions_autorisees);
        $this->assertFalse($role->gestion_deleguee);
        $this->assertNull($role->description, 'La phrase générée par l’ancien site est retirée');
        $this->assertSame('Le vrai texte de présentation.', Role::where('nom', 'Autre boquette')->value('description'));

        $zident = $role->niveaux()->where('nom', 'Zident')->firstOrFail();
        $motiv = $role->niveaux()->where('nom', 'Motiv’ss')->firstOrFail();
        $this->assertLessThan($motiv->rang, $zident->rang, 'Zident au-dessus de Motiv’ss');
        $this->assertTrue($zident->est_chef, 'Un rôle neuf garde un niveau chef²');

        $this->assertSame($zident->id, $role->membres()->where('pg_id', $chacal->id)->value('niveau_id'));
        $this->assertSame($motiv->id, $role->membres()->where('pg_id', $pinpin->id)->value('niveau_id'));

        $this->assertSame(2, $rapport->rolesCrees);
        $this->assertSame(3, $rapport->membresAjoutes);
        $this->assertSame(1, $rapport->annuaireSansPg, 'Une personne sans PG n’est pas reprise');
        $this->assertSame(1, $rapport->telephonesInvalides, '« pas un numéro » n’est pas repris');
        $this->assertNull($pinpin->refresh()->telephone);
    }

    public function test_telephone_et_nom_completent_seulement_ce_qui_manque(): void
    {
        $chacal = $this->pgRepris('Chacal', '12', 1);
        $pinpin = $this->pgRepris('Pinpin', '34-56', 2, ['prenom' => 'Déjà', 'nom' => 'Connu', 'telephone' => '07 00 00 00 00']);

        $rapport = $this->reprendre($this->annuaireJson());

        $chacal->refresh();
        $this->assertSame('06 12 34 56 78', $chacal->telephone);
        $this->assertSame('Camille', $chacal->prenom);
        $this->assertSame('DUPONT MARTIN', $chacal->nom);

        $pinpin->refresh();
        $this->assertSame('07 00 00 00 00', $pinpin->telephone, 'Un numéro déjà saisi n’est pas écrasé');
        $this->assertSame('Connu', $pinpin->nom);

        $this->assertSame(1, $rapport->telephonesRepris);
        $this->assertSame(0, $rapport->telephonesInvalides, 'Pinpin a déjà un numéro : le sien n’est même pas examiné');
        $this->assertSame(1, $rapport->nomsCompletes);
    }

    public function test_une_personne_ambigue_n_est_pas_reprise(): void
    {
        $this->pgRepris('Chacal', '12', 1);
        $this->pgRepris('Chacal', '12', 2, ['promo' => '224']);

        $rapport = $this->reprendre($this->annuaireJson());

        $this->assertSame(2, $rapport->annuaireAmbigus, 'Chacal apparaît dans deux boquettes');
        $this->assertSame(0, Role::where('nom', 'Boquette test')->firstOrFail()->membres()->count());
    }

    public function test_un_role_existant_est_reutilise_sans_doublon(): void
    {
        $chacal = $this->pgRepris('Chacal', '12', 1);
        $this->reprendre($this->annuaireJson());
        $rapport = $this->reprendre($this->annuaireJson());

        $this->assertSame(0, $rapport->rolesCrees);
        $this->assertSame(2, $rapport->rolesExistants);
        $this->assertSame(0, $rapport->membresAjoutes);
        $this->assertSame(2, $rapport->annuaireDejaMembres);
        $this->assertSame(2, Role::count());
        $this->assertSame(1, Role::where('nom', 'Boquette test')->firstOrFail()->membres()->where('pg_id', $chacal->id)->count());
    }

    public function test_le_fichier_php_de_l_ancien_site_est_lu_sans_etre_execute(): void
    {
        $php = "<?php\n\$json = <<<'JSON'\n".$this->annuaireJson()."\nJSON;\nreturn json_decode(\$json, true);\n";

        $boquettes = app(MigrationAnnuaire::class)->lire($php);

        $this->assertCount(2, $boquettes);
        $this->assertSame('Boquette test', $boquettes[0]['nom']);
    }

    public function test_un_fichier_illisible_est_refuse(): void
    {
        $this->expectException(RuntimeException::class);

        app(MigrationAnnuaire::class)->lire('pas du tout du JSON');
    }
}
