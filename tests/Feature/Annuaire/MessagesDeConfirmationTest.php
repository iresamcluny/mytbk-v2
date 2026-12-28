<?php

namespace Tests\Feature\Annuaire;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Groupe;
use App\Domaines\Annuaire\Pg;
use App\Livewire\Annuaire\FichePg;
use App\Livewire\Annuaire\Groupes;
use App\Livewire\Annuaire\ListePg;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Après une action, l'admin voit le message de confirmation sur la page où il
 * est : le cadre du gabarit ne se redessine pas après une action Livewire.
 */
class MessagesDeConfirmationTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_fiche_pg_dit_que_l_etat_a_change(): void
    {
        $this->actingAs($this->adminIresam());

        Livewire::test(FichePg::class, ['pg' => Pg::factory()->create()])
            ->set('nouvelEtat', EtatCompte::Desactive->value)->set('motifEtat', 'Parti')
            ->call('changerEtat')
            ->assertSee('État du compte changé.');
    }

    public function test_la_liste_des_comptes_dit_que_le_compte_est_cree(): void
    {
        Notification::fake();
        $this->actingAs($this->adminIresam());

        Livewire::test(ListePg::class)
            ->set('prenom', 'Jean')->set('nom', 'Essai')->set('email', 'jean.essai@example.test')
            ->call('creer')
            ->assertHasNoErrors()
            ->assertSee('Compte créé');
    }

    public function test_la_page_des_groupes_dit_combien_de_comptes_ont_change(): void
    {
        $this->actingAs($this->adminIresam());
        $groupe = Groupe::factory()->create();
        $groupe->membres()->attach(Pg::factory()->count(2)->create());

        Livewire::test(Groupes::class)
            ->set('groupeChoisi', $groupe->id)->set('motif', 'Fin d’année')
            ->call('changerEtat', EtatCompte::Desactive->value)
            ->assertSee('2 compte(s) modifié(s).');
    }
}
