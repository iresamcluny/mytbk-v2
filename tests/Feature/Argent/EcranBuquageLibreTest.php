<?php

namespace Tests\Feature\Argent;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Permission;
use App\Livewire\Argent\BuquageLibre;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * L'écran « Buquage libre » (mode service) : chercher le PG, débiter ou
 * créditer avec description et motif, annuler avec un motif.
 */
class EcranBuquageLibreTest extends TestCase
{
    use RefreshDatabase;

    private Pg $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = Pg::factory()->create(['buque' => 'Pichet']);
        app(Journal::class)->ouvrirCompte(Entite::Asso, $this->client->id);
        app(Journal::class)->ouvrirCompte(Entite::Mp, $this->client->id);
    }

    private function enModeService(array $permissions, ?Entite $entite = Entite::Asso): Pg
    {
        $pg = Pg::factory()->create(['buque' => 'Tresorier']);
        $this->donnerRole($pg, $permissions)->update(['entite' => $entite]);
        $this->actingAs($pg)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $pg->id)->value('id')]);

        return $pg;
    }

    private function solde(Entite $entite = Entite::Asso): int
    {
        return app(Journal::class)->solde($entite, $this->client->id);
    }

    public function test_sans_la_permission_l_ecran_est_interdit(): void
    {
        $this->enModeService([Permission::Tresorerie, Permission::RechargerALAncienne]);
        Livewire::test(BuquageLibre::class)->assertForbidden();
        $this->get(route('service.buquage-libre'))->assertForbidden();
        $this->get(route('service.tableau'))->assertDontSee('Buquage libre');

        $this->post('/mode/pg');
        Livewire::test(BuquageLibre::class)->assertForbidden();
    }

    public function test_la_page_s_ouvre_depuis_les_outils_et_le_menu(): void
    {
        $this->enModeService([Permission::BuquageLibre]);

        $this->get(route('service.tableau'))->assertSee('Buquage libre')->assertSee(route('service.buquage-libre'));
        $this->get(route('service.buquage-libre'))->assertOk()->assertSee('Que faire ?')->assertSee('Compte <strong>Asso</strong>', false);
    }

    public function test_debiter_puis_annuler_avec_un_motif(): void
    {
        $auteur = $this->enModeService([Permission::BuquageLibre]);

        $ecran = Livewire::test(BuquageLibre::class)
            ->set('recherche', 'Pichet')->assertSee('Pichet')
            ->call('choisirCible', $this->client->id)
            ->set('montant', '12,50')
            ->set('description', 'Pull taille M')
            ->call('buquer')
            ->assertSet('erreur', 'Le motif est obligatoire : pourquoi ce buquage libre ?');
        $this->assertSame(0, $this->solde());

        $ecran->set('motif', 'Commande du gala')->call('buquer')
            ->assertSet('erreur', null)
            ->assertSet('cibleId', null)
            ->assertSee('Pull taille M (motif : Commande du gala)');
        $this->assertSame(-1250, $this->solde());

        $m = Mouvement::de(Entite::Asso)->where('type', TypeMouvement::BuquageLibre->value)->sole();
        $this->assertSame($auteur->id, $m->operateur_pg_id);

        $ecran->call('demanderAnnulation', $m->id)->assertSee('Pourquoi annuler ?')
            ->call('annuler')->assertSet('erreur', 'Dis pourquoi tu annules ce buquage libre.')
            ->set('motifAnnulation', 'Mauvaise personne')->call('annuler')
            ->assertSet('erreur', null)->assertSet('aAnnuler', null)
            ->assertSee('Aucun buquage libre à annuler.');
        $this->assertSame(0, $this->solde());
    }

    public function test_crediter(): void
    {
        $this->enModeService([Permission::BuquageLibre]);

        Livewire::test(BuquageLibre::class)
            ->call('choisirCible', $this->client->id)
            ->set('sens', 'credit')->set('montant', '4')->set('description', 'Trop-perçu')->set('motif', 'Erreur de prix')
            ->call('buquer')->assertSet('erreur', null);

        $this->assertSame(400, $this->solde());
    }

    public function test_un_role_asso_ne_touche_pas_le_compte_mp_meme_en_trichant(): void
    {
        $this->enModeService([Permission::BuquageLibre], Entite::Asso);

        Livewire::test(BuquageLibre::class)
            ->assertDontSee('Quel compte ?')
            ->set('entite', (string) Entite::Mp->value)
            ->call('choisirCible', $this->client->id)
            ->set('montant', '5')->set('description', 'x')->set('motif', 'y')
            ->call('buquer')->assertSet('erreur', 'Choisis le compte.');

        $this->assertSame(0, $this->solde(Entite::Mp));
    }

    public function test_un_role_sans_entite_choisit_le_compte(): void
    {
        $this->enModeService([Permission::BuquageLibre], null);

        Livewire::test(BuquageLibre::class)
            ->assertSee('Quel compte ?')
            ->set('entite', (string) Entite::Mp->value)
            ->call('choisirCible', $this->client->id)
            ->set('sens', 'credit')->set('montant', '3')->set('description', 'x')->set('motif', 'y')
            ->call('buquer')->assertSet('erreur', null);

        $this->assertSame(300, $this->solde(Entite::Mp));
        $this->assertSame(0, $this->solde());
    }

    public function test_on_ne_se_trouve_pas_soi_meme_dans_la_recherche(): void
    {
        $this->enModeService([Permission::BuquageLibre]);

        Livewire::test(BuquageLibre::class)->set('recherche', 'Tresorier')->assertDontSee('wire:click="choisirCible', false);
    }
}
