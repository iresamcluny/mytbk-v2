<?php

namespace Tests\Feature\Caisse;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Caisse\BuquageRefuse;
use App\Domaines\Caisse\Buqueur;
use App\Domaines\Caisse\Caisse;
use App\Domaines\Caisse\EnrolementCaisse;
use App\Domaines\Caisse\VenteHorsLigne;
use App\Domaines\Droits\Permission;
use App\Domaines\Pians\Pians;
use App\Livewire\Pians\ListePians;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class SuppressionDesBarsTest extends TestCase
{
    use RefreshDatabase;

    private function caisseEnregistree(Pians $bar): array
    {
        $caisse = $bar->caisses()->create(['nom' => 'Caisse '.$bar->nom.' 1']);
        $enrolement = app(EnrolementCaisse::class);
        $jeton = $enrolement->enregistrerLePc($enrolement->genererCode($this->adminIresam(), $caisse));

        return [$caisse, $jeton];
    }

    public function test_un_bar_supprime_sort_de_la_liste_et_sa_caisse_ne_s_ouvre_plus_puis_revient(): void
    {
        $bar = Pians::factory()->create();
        [, $jeton] = $this->caisseEnregistree($bar);
        $ecran = Livewire::actingAs($this->adminIresam())->test(ListePians::class);

        $ecran->call('supprimer', $bar->id)->assertSee('Bars supprimés');

        $this->assertFalse($bar->refresh()->actif);
        $this->assertNull(app(EnrolementCaisse::class)->caisseDuJeton($jeton));
        $this->assertDatabaseHas('historique', ['action' => 'pians.supprime']);

        $ecran->call('restaurer', $bar->id)->assertDontSee('Bars supprimés');

        $this->assertTrue($bar->refresh()->actif);
        $this->assertNotNull(app(EnrolementCaisse::class)->caisseDuJeton($jeton));
    }

    public function test_le_role_d_un_bar_supprime_perd_son_mode_service_et_ne_buque_plus(): void
    {
        $bar = Pians::factory()->create();
        $serveur = Pg::factory()->create();
        $this->donnerRole($serveur, [Permission::Buquer], $bar);
        $this->assertCount(1, $serveur->rolesPourModeService());

        Livewire::actingAs($this->adminIresam())->test(ListePians::class)->call('supprimer', $bar->id);

        $this->assertCount(0, $serveur->rolesPourModeService());
        $this->expectException(BuquageRefuse::class);
        app(Buqueur::class)->verifierServeur($serveur, $bar->refresh());
    }

    public function test_un_bar_avec_une_vente_hors_ligne_a_traiter_ne_se_supprime_pas(): void
    {
        $bar = Pians::factory()->create();
        VenteHorsLigne::create([
            'uuid' => (string) Str::uuid(), 'origine' => VenteHorsLigne::PAPIER, 'entite' => $bar->entite,
            'pians_id' => $bar->id, 'effectue_le' => now(), 'lignes' => [], 'total_centimes' => 100,
            'statut' => VenteHorsLigne::REFUSEE, 'recue_le' => now(),
        ]);

        Livewire::actingAs($this->adminIresam())->test(ListePians::class)
            ->call('supprimer', $bar->id)
            ->assertSee('des ventes hors ligne à traiter');

        $this->assertTrue($bar->refresh()->actif);
    }

    public function test_le_nom_d_un_bar_supprime_invite_a_le_restaurer(): void
    {
        $bar = Pians::factory()->create(['actif' => false]);

        Livewire::actingAs($this->adminIresam())->test(ListePians::class)
            ->set('nom', $bar->nom)
            ->call('creer')
            ->assertHasErrors('nom')
            ->assertSee('restaure-le');
    }

    public function test_un_poste_de_caisse_se_supprime_et_le_suivant_ne_double_pas_de_nom(): void
    {
        $bar = Pians::factory()->create();
        [$premiere, $jeton] = $this->caisseEnregistree($bar);
        $ecran = Livewire::actingAs($this->adminIresam())->test(ListePians::class)->call('ajouterPoste', $bar->id);

        $ecran->call('supprimerCaisse', $premiere->id)->call('ajouterPoste', $bar->id);

        $this->assertNull(app(EnrolementCaisse::class)->caisseDuJeton($jeton));
        $this->assertEqualsCanonicalizing(
            ['Caisse '.$bar->nom.' 1', 'Caisse '.$bar->nom.' 2'],
            Caisse::where('pians_id', $bar->id)->pluck('nom')->all(),
        );
    }
}
