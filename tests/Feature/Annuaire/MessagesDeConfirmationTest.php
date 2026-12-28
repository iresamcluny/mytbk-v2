<?php

namespace Tests\Feature\Annuaire;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Groupe;
use App\Domaines\Annuaire\Pg;
use App\Livewire\Annuaire\FichePg;
use App\Livewire\Annuaire\Groupes;
use App\Livewire\Annuaire\ListePg;
use App\Livewire\Droits\GestionRole;
use App\Livewire\Mytbk\MonCompte;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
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

    public function test_mon_compte_et_la_page_d_un_role_disent_que_c_est_fait(): void
    {
        $this->actingAs($admin = $this->adminIresam());

        Livewire::test(MonCompte::class)->set('telephone', '06 12 34 56 78')->call('enregistrerTelephone')
            ->assertSee('Ton numéro de téléphone est enregistré.');

        $role = $admin->appartenances()->firstOrFail()->role;
        Livewire::test(GestionRole::class, ['role' => $role])
            ->set('pgChoisi', Pg::factory()->create()->id)
            ->set('niveauPourNouveau', (string) $role->niveaux()->firstOrFail()->id)
            ->call('ajouterMembre')
            ->assertSee('C’est fait.');
    }

    /** Un écran qui laisse un message sans l'afficher : on croit que le bouton n'a rien fait. */
    public function test_chaque_ecran_qui_laisse_un_message_l_affiche(): void
    {
        $oublis = [];
        foreach (File::allFiles(app_path('Livewire')) as $fichier) {
            $code = $fichier->getContents();
            if (! str_contains($code, "session()->flash('message'") || str_contains($code, 'redirect') || ! preg_match("/view\('(ecrans[^']*)'/", $code, $m)) {
                continue;
            }
            $vue = File::get(view($m[1])->getPath());
            if (! str_contains($vue, '<x-message-action') && ! str_contains($vue, "session('message')")) {
                $oublis[] = $fichier->getRelativePathname();
            }
        }

        $this->assertSame([], $oublis, 'Pose <x-message-action /> en haut de la vue de ces écrans.');
    }

    /** Un refus affiché en haut d'une longue page ne se voit pas depuis le bouton : il reste collé en haut de l'écran. */
    public function test_chaque_refus_passe_par_le_message_colle_en_haut(): void
    {
        $oublis = [];
        foreach (File::allFiles(resource_path('views/ecrans')) as $vue) {
            if (preg_match('/^    @if \(\$(erreur|message)\)\n        <flux:callout/m', $vue->getContents())) {
                $oublis[] = $vue->getRelativePathname();
            }
        }

        $this->assertSame([], $oublis, 'Pose <x-message-action :$erreur /> (ou :$message) à la place.');
        $this->assertStringContainsString('class="message-action" role="status"', Blade::render('<x-message-action erreur="Solde insuffisant" />'));
        $this->assertStringContainsString('Solde insuffisant', Blade::render('<x-message-action :$message />', ['message' => ['type' => 'erreur', 'texte' => 'Solde insuffisant']]));
    }
}
