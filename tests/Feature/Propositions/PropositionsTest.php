<?php

namespace Tests\Feature\Propositions;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Droits\Permission;
use App\Domaines\Droits\Role;
use App\Domaines\Propositions\Proposition;
use App\Domaines\Propositions\PropositionRefusee;
use App\Domaines\Propositions\Propositions;
use App\Domaines\Reglages\Reglages;
use App\Domaines\Rgpd\DonneesPersonnelles;
use App\Domaines\Rgpd\ExportDonnees;
use App\Livewire\Propositions\Ameliorations;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PropositionsTest extends TestCase
{
    use RefreshDatabase;

    private function roleQuiRecoit(Pg $membre): Role
    {
        $role = Role::factory()->create(['nom' => 'ViZi', 'permissions_autorisees' => [Permission::RecevoirPropositions->value]]);
        $niveau = $role->niveaux()->create(['nom' => 'Membre', 'rang' => 1, 'permissions' => [Permission::RecevoirPropositions->value]]);
        $role->membres()->create(['pg_id' => $membre->id, 'niveau_id' => $niveau->id]);

        return $role;
    }

    public function test_un_pg_ecrit_a_un_role_qui_repond(): void
    {
        $auteur = Pg::factory()->create();
        $vizi = Pg::factory()->create();
        $role = $this->roleQuiRecoit($vizi);

        Livewire::actingAs($auteur)->test(Ameliorations::class)
            ->assertSee('ViZi')->assertDontSee('data-test="recues"', false)
            ->set('destinataire', (string) $role->id)->set('texte', 'Un bouton plus gros')->call('envoyer')
            ->assertSet('texte', '')->assertSee('Un bouton plus gros');

        $proposition = Proposition::sole();
        Livewire::actingAs($vizi)->test(Ameliorations::class)
            ->assertSee('Un bouton plus gros')
            ->set("reponses.{$proposition->id}", 'Bonne idée')->call('traiter', $proposition->id);

        $this->assertNotNull($proposition->fresh()->traitee_le);
        Livewire::actingAs($auteur)->test(Ameliorations::class)->assertSee('Bonne idée');
    }

    public function test_iresam_ne_lit_que_pour_les_admins_et_un_tiers_ne_traite_rien(): void
    {
        $auteur = Pg::factory()->create();
        app(Propositions::class)->proposer($auteur, null, 'Pour iresam');
        $admin = $this->adminIresam();

        $this->assertSame(1, app(Propositions::class)->recues($admin)->count());
        $tiers = Pg::factory()->create();
        $this->assertFalse(app(Propositions::class)->peutRecevoir($tiers));
        $this->assertSame(0, app(Propositions::class)->recues($tiers)->count());

        $this->expectException(ModelNotFoundException::class);
        app(Propositions::class)->traiter($tiers, Proposition::sole()->id, null);
    }

    public function test_les_envois_sont_limites_et_le_destinataire_verifie(): void
    {
        Reglages::definir('propositions.max_par_jour', 1, null);
        $auteur = Pg::factory()->create();
        $sansDroit = Role::factory()->create();

        try {
            app(Propositions::class)->proposer($auteur, $sansDroit->id, 'x');
            $this->fail('Destinataire refusé attendu.');
        } catch (PropositionRefusee) {
        }
        app(Propositions::class)->proposer($auteur, null, 'une');
        $this->expectException(PropositionRefusee::class);
        app(Propositions::class)->proposer($auteur, null, 'deux');
    }

    public function test_l_anonymisation_efface_les_textes(): void
    {
        $auteur = Pg::factory()->create();
        app(Propositions::class)->proposer($auteur, null, 'Signé Machin');

        $this->assertStringContainsString('Signé Machin', json_encode(app(ExportDonnees::class)->pour($auteur), JSON_UNESCAPED_UNICODE));
        app(DonneesPersonnelles::class)->anonymiser($auteur, $this->adminIresam()->id);

        $this->assertSame('Effacé (compte anonymisé)', Proposition::sole()->texte);
    }

    public function test_la_migration_ouvre_les_propositions_au_burss(): void
    {
        $role = Role::factory()->create(['nom' => "Bur'ss", 'pians_id' => null, 'permissions_autorisees' => []]);
        $niveau = $role->niveaux()->create(['nom' => 'Membre', 'rang' => 1, 'permissions' => []]);

        (require database_path('migrations/2026_12_28_300002_burss_recoit_les_propositions.php'))->up();

        $this->assertSame([Permission::RecevoirPropositions->value], $niveau->fresh()->permissions);
        $this->assertSame([$role->id], app(Propositions::class)->rolesDestinataires()->pluck('id')->all());
    }

    public function test_deux_admins_traitent_la_meme_proposition_le_second_lit_un_message(): void
    {
        $auteur = Pg::factory()->create();
        app(Propositions::class)->proposer($auteur, null, 'Un bouton plus gros');
        $proposition = Proposition::sole();
        $second = Livewire::actingAs($this->adminIresam())->test(Ameliorations::class)->set("reponses.{$proposition->id}", 'Non');
        app(Propositions::class)->traiter($this->adminIresam(), $proposition->id, 'Oui');

        $second->call('traiter', $proposition->id)->assertOk()->assertSee('vient d’être traitée');

        $this->assertSame('Oui', $proposition->fresh()->reponse);
        $this->assertSame(1, $auteur->notifications()->count());
    }
}
