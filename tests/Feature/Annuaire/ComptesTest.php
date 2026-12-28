<?php

namespace Tests\Feature\Annuaire;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\GestionComptes;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Entite;
use App\Domaines\Historique\Historique;
use App\Livewire\Mytbk\MonCompte;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use Tests\TestCase;

/**
 * États d'un compte et droit à l'alcool (§ 2.5 et 2.6).
 */
class ComptesTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_compte_desactive_ne_se_connecte_pas(): void
    {
        $pg = Pg::factory()->etat(EtatCompte::Desactive)->create();

        Volt::test('auth.login')->set('identifiant', $pg->email)->set('password', 'password')->call('login')->assertHasErrors('identifiant');

        $this->assertGuest();
    }

    public function test_un_compte_bloque_zk_peut_se_connecter_pour_recharger(): void
    {
        $pg = Pg::factory()->zk()->create();

        Volt::test('auth.login')->set('identifiant', $pg->email)->set('password', 'password')->call('login')->assertHasNoErrors();

        $this->assertAuthenticatedAs($pg);
    }

    public function test_un_pg_desactive_pendant_sa_session_est_deconnecte(): void
    {
        $pg = Pg::factory()->create();
        $this->actingAs($pg)->get('/accueil')->assertOk();

        $pg->update(['etat' => EtatCompte::Desactive]);

        $this->actingAs($pg)->get('/accueil')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_changer_l_etat_est_journalise(): void
    {
        $admin = $this->adminIresam();
        $pg = Pg::factory()->create();

        app(GestionComptes::class)->changerZk($pg, Entite::Asso, true, 'Perte de carte', $admin->id);

        $ligne = Historique::de($pg)->first();
        $this->assertSame('compte.zk', $ligne->action);
        $this->assertSame('Asso', $ligne->details['entite']);
        $this->assertSame($admin->id, $ligne->auteur_pg_id);
        $this->assertSame('Perte de carte', $ligne->details['motif']);
    }

    public function test_le_pg_peut_se_mettre_sans_alcool_lui_meme(): void
    {
        $pg = Pg::factory()->create();

        Livewire::actingAs($pg)->test(MonCompte::class)->set('dureeJours', 30)->call('passerSansAlcool');

        $this->assertFalse($pg->fresh()->avec_alcool);
        $this->assertSame('compte.sans_alcool_volontaire', Historique::de($pg)->first()->action);
    }

    public function test_le_droit_a_l_alcool_change_avec_un_motif(): void
    {
        $pg = Pg::factory()->create();

        $this->expectException(\InvalidArgumentException::class);
        app(GestionComptes::class)->definirDroitAlcool($pg, false, '  ', null);
    }
}
