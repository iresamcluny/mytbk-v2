<?php

namespace Tests\Feature\Historique;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Droits\GestionRoles;
use App\Domaines\Droits\Permission as P;
use App\Domaines\Historique\Historique;
use App\Domaines\Historique\LectureHistorique;
use App\Domaines\Pians\Pians;
use App\Livewire\Droits\GestionRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * L'historique s'affiche en phrases, jamais en codes ni en JSON.
 */
class LectureHistoriqueTest extends TestCase
{
    use RefreshDatabase;

    public function test_l_ecran_d_un_role_raconte_l_historique_en_phrases(): void
    {
        $admin = $this->adminIresam();
        $chef = Pg::factory()->create();
        $nouveau = Pg::factory()->create();
        $roles = app(GestionRoles::class);
        $bb = $roles->creerRole($admin, 'bb', [P::Buquer, P::VoirStats], $chef, Pians::factory()->create(['nom' => 'bb']));
        $motivss = $roles->creerNiveau($admin, $bb, 'motiv’ss', [P::Buquer]);
        $roles->ajouterMembre($admin, $bb, $nouveau, $motivss);

        Livewire::actingAs($admin)->test(GestionRole::class, ['role' => $bb])
            ->assertSee('Membre ajouté')
            ->assertSee('PG : '.$nouveau->nomAffiche())
            ->assertSee('Niveau : motiv’ss')
            ->assertSee('Niveau créé')
            ->assertSee('Permissions : Buquer')
            ->assertDontSee('role.membre_ajoute')
            ->assertDontSee('&quot;pg_id&quot;', false)
            ->assertDontSee('membre·s');
    }

    public function test_une_action_sans_phrase_garde_son_code_et_ses_details_restent_lisibles(): void
    {
        $ligne = new Historique(['action' => 'truc.inconnu', 'details' => [
            'motif' => 'Erreur de saisie',
            'actif' => true,
            'niveau_id' => 12,
            'nombre_de_lignes' => 3,
            'apres' => ['nom' => 'zident', 'permissions' => ['buquer', 'voir_stats']],
            'vide' => null,
        ]]);

        $this->assertSame('truc.inconnu', LectureHistorique::phrase($ligne));
        $this->assertSame([
            'Motif : Erreur de saisie',
            'Activé : oui',
            'Nombre de lignes : 3',
            'Après : nom zident ; permissions Buquer, Voir les stats',
        ], LectureHistorique::details($ligne));
    }

    public function test_un_pg_introuvable_et_une_longue_liste_restent_lisibles(): void
    {
        $pg = Pg::factory()->create();
        $ligne = new Historique(['action' => 'role.membres_ajoutes', 'details' => ['pg_ids' => [$pg->id, 999001, 999002, 999003, 999004, 999005, 999006, 999007]]]);

        $details = LectureHistorique::details($ligne, LectureHistorique::nomsDesPg([$ligne]));

        $this->assertSame('Membres ajoutés', LectureHistorique::phrase($ligne));
        $this->assertStringStartsWith('PG : '.$pg->nomAffiche().', compte n° 999001', $details[0]);
        $this->assertStringEndsWith('et 2 autres', $details[0]);
    }
}
