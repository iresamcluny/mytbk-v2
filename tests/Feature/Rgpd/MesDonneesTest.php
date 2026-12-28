<?php

namespace Tests\Feature\Rgpd;

use App\Domaines\Annuaire\Pg;
use App\Livewire\Rgpd\MesDonnees;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * L'écran « Mes données » : voir, corriger prénom et nom (avec retour en
 * arrière), demander l'effacement (retirable).
 */
class MesDonneesTest extends TestCase
{
    use RefreshDatabase;

    public function test_l_ecran_montre_ce_qui_est_garde(): void
    {
        $pg = Pg::factory()->create(['prenom' => 'Alice', 'nom' => 'Martin', 'email' => 'alice@example.test']);

        $this->actingAs($pg)->get('/settings/donnees')
            ->assertOk()
            ->assertSee('Alice Martin')
            ->assertSee('alice@example.test')
            ->assertSee('Ton mail se change dans « Mon compte »')
            ->assertSee('Télécharger mes données')
            ->assertSee('Demander l’effacement', false);
    }

    public function test_le_pg_corrige_son_nom_puis_annule(): void
    {
        $pg = Pg::factory()->create(['prenom' => 'Alise', 'nom' => 'Martin']);

        Livewire::actingAs($pg)->test(MesDonnees::class)
            ->call('modifier')
            ->set('prenom', 'Alice')
            ->call('enregistrer')
            ->assertSet('enModification', false)
            ->assertSee('Correction enregistrée');
        $this->assertSame('Alice', $pg->fresh()->prenom);

        Livewire::actingAs($pg)->test(MesDonnees::class)
            ->call('modifier')
            ->set('prenom', 'Alicia')
            ->call('enregistrer')
            ->call('annulerCorrection');
        $this->assertSame('Alice', $pg->fresh()->prenom);
    }

    public function test_l_historique_note_les_champs_changes_sans_les_valeurs(): void
    {
        $pg = Pg::factory()->create(['prenom' => 'Alise', 'nom' => 'Martin']);

        Livewire::actingAs($pg)->test(MesDonnees::class)->call('modifier')->set('prenom', 'Alice')->call('enregistrer');

        $ligne = DB::table('historique')->where('action', 'compte.identite_corrigee')->first();
        $this->assertSame('{"champs":["prenom"]}', $ligne->details);
        $this->assertStringNotContainsString('Alis', $ligne->details);
    }

    public function test_corriger_sans_rien_changer_ne_note_rien(): void
    {
        $pg = Pg::factory()->create(['prenom' => 'Alice', 'nom' => 'Martin']);

        Livewire::actingAs($pg)->test(MesDonnees::class)->call('modifier')->call('enregistrer');

        $this->assertDatabaseMissing('historique', ['action' => 'compte.identite_corrigee']);
    }

    public function test_le_pg_ne_corrige_que_lui_meme(): void
    {
        $moi = Pg::factory()->create(['prenom' => 'Moi']);
        $autre = Pg::factory()->create(['prenom' => 'Autre']);

        Livewire::actingAs($moi)->test(MesDonnees::class)->call('modifier')->set('prenom', 'Nouveau')->call('enregistrer');

        $this->assertSame('Autre', $autre->fresh()->prenom);
    }

    public function test_le_pg_demande_puis_retire_l_effacement_depuis_l_ecran(): void
    {
        $pg = Pg::factory()->create();

        Livewire::actingAs($pg)->test(MesDonnees::class)
            ->call('demanderEffacement')
            ->assertSee('Demande envoyée')
            ->call('retirerDemande')
            ->assertDontSee('Demande envoyée');

        $this->assertDatabaseHas('historique', ['action' => 'rgpd.effacement_retire']);
    }

    public function test_un_nom_trop_long_est_refuse(): void
    {
        $pg = Pg::factory()->create();

        Livewire::actingAs($pg)->test(MesDonnees::class)->call('modifier')->set('nom', str_repeat('a', 81))->call('enregistrer')->assertHasErrors('nom');
    }

    public function test_le_menu_des_reglages_donne_acces_a_mes_donnees(): void
    {
        $this->actingAs(Pg::factory()->create())->get('/settings/compte')->assertSee('Mes données');
    }
}
