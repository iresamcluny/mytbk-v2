<?php

namespace Tests\Feature\Rechargement;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Argent\MoyenDeRechargement;
use App\Domaines\Argent\Rechargements;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Permission;
use App\Livewire\Rechargement\RechargerUnCompte;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * L'écran « Recharger un compte » (mode service) : chercher le PG, choisir le
 * moyen, créditer, annuler.
 */
class EcranRechargerUnCompteTest extends TestCase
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

    /** Un PG en mode service avec un rôle de série (lié à un compte) qui a ces permissions. */
    private function enModeService(array $permissions, ?Entite $entite = Entite::Asso): Pg
    {
        $pg = Pg::factory()->create();
        $role = $this->donnerRole($pg, $permissions);
        $role->update(['entite' => $entite]);
        $this->actingAs($pg)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $pg->id)->value('id')]);

        return $pg;
    }

    private function solde(Entite $entite = Entite::Asso): int
    {
        return app(Journal::class)->solde($entite, $this->client->id);
    }

    public function test_sans_le_bon_role_l_ecran_est_interdit(): void
    {
        $this->enModeService([Permission::VoirNegatss]);
        Livewire::test(RechargerUnCompte::class)->assertForbidden();

        $this->post('/mode/pg');
        Livewire::test(RechargerUnCompte::class)->assertForbidden();
    }

    public function test_la_page_s_ouvre_depuis_les_outils_du_role(): void
    {
        $this->enModeService([Permission::RechargerALAncienne]);

        $this->get(route('service.tableau'))->assertSee('Recharger un compte');
        $this->get(route('service.recharger'))->assertOk()->assertSee('Payé comment ?');
    }

    public function test_recharger_par_cheque_puis_annuler(): void
    {
        $auteur = $this->enModeService([Permission::RechargerALAncienne]);

        $ecran = Livewire::test(RechargerUnCompte::class)
            ->set('recherche', 'Pichet')->assertSee('Pichet')
            ->call('choisirCible', $this->client->id)
            ->set('moyen', 'cheque')
            ->set('montant', '25')
            ->call('recharger')
            ->assertSet('erreur', 'Indique la référence du chèque : la compta en a besoin pour le rapprocher.');
        $this->assertSame(0, $this->solde());

        $ecran->set('reference', 'n° 1234567 CA')->call('recharger')->assertSet('erreur', null);
        $this->assertSame(2500, $this->solde());

        $m = Mouvement::de(Entite::Asso)->where('type', TypeMouvement::ApproCheque->value)->sole();
        $this->assertSame($auteur->id, $m->operateur_pg_id);
        $this->assertSame('Chèque : n° 1234567 CA', $m->motif);

        $ecran->assertSee('Chèque : n° 1234567 CA')->call('annuler', $m->id)->assertSet('erreur', null);
        $this->assertSame(0, $this->solde());
        $ecran->assertDontSee('Chèque : n° 1234567 CA');
    }

    public function test_un_double_clic_ne_credite_qu_une_fois(): void
    {
        $this->enModeService([Permission::RechargerALAncienne]);

        $ecran = Livewire::test(RechargerUnCompte::class);
        $uuid = $ecran->get('uuid');
        $ecran->call('choisirCible', $this->client->id)->set('montant', '10')->call('recharger');
        $ecran->set('uuid', $uuid)->call('choisirCible', $this->client->id)->set('montant', '10')->call('recharger');

        $this->assertSame(1000, $this->solde());
    }

    public function test_un_role_appro_liquide_mp_ne_propose_que_le_liquide_du_compte_mp(): void
    {
        $this->enModeService([Permission::ApproLiquideMp], Entite::Mp);

        Livewire::test(RechargerUnCompte::class)
            ->assertSet('entite', '2')
            ->assertSet('moyen', 'liquide')
            ->assertDontSee('Virement')
            ->set('moyen', 'cheque')
            ->call('choisirCible', $this->client->id)->set('montant', '10')->call('recharger')
            ->assertSet('erreur', 'Choisis le compte et le moyen de paiement.');

        Livewire::test(RechargerUnCompte::class)
            ->call('choisirCible', $this->client->id)->set('montant', '10')->call('recharger')
            ->assertSet('erreur', null);

        $this->assertSame(1000, $this->solde(Entite::Mp));
        $this->assertSame(0, $this->solde(Entite::Asso));
    }

    public function test_un_role_d_une_serie_ne_touche_pas_l_autre_compte(): void
    {
        $this->enModeService([Permission::RechargerALAncienne], Entite::Asso);

        Livewire::test(RechargerUnCompte::class)
            ->set('entite', '2')
            ->call('choisirCible', $this->client->id)->set('montant', '10')->call('recharger')
            ->assertSet('erreur', 'Choisis le compte et le moyen de paiement.');

        $this->assertSame(0, $this->solde(Entite::Mp));
    }

    public function test_un_rechargement_hors_bornes_est_refuse(): void
    {
        $this->enModeService([Permission::RechargerALAncienne]);

        Livewire::test(RechargerUnCompte::class)
            ->call('choisirCible', $this->client->id)->set('montant', '1000')->call('recharger')
            ->assertSet('erreur', 'Le montant doit être entre 5,00 € et 200,00 €.');

        $this->assertSame(0, $this->solde());
    }

    /**
     * Mauvais réseau : le rechargement est passé, mais la réponse s'est perdue et la page garde
     * le même identifiant d'opération. Le suivant (un autre PG) ne doit pas rester refusé.
     */
    public function test_apres_une_reponse_perdue_le_rechargement_suivant_passe(): void
    {
        $auteur = $this->enModeService([Permission::RechargerALAncienne]);
        $suivant = Pg::factory()->create(['buque' => 'Bock']);
        app(Journal::class)->ouvrirCompte(Entite::Asso, $suivant->id);

        $ecran = Livewire::test(RechargerUnCompte::class);
        // Le premier rechargement arrive au serveur, sa réponse ne revient pas.
        app(Rechargements::class)->crediter($auteur, $this->client, Entite::Asso, MoyenDeRechargement::Liquide, 1000, null, $ecran->get('uuid'));

        // La page le dit et ne crédite rien : le trésorier regarde la liste, puis valide.
        $ecran->call('choisirCible', $suivant->id)->set('montant', '20')->call('recharger')
            ->assertSet('erreur', 'Le rechargement d’avant était bien passé : il est dans la liste en dessous. Si celui-ci en est un autre, valide à nouveau.');
        $this->assertSame(0, app(Journal::class)->solde(Entite::Asso, $suivant->id));

        $ecran->call('recharger')->assertSet('erreur', null);

        $this->assertSame(1000, $this->solde());
        $this->assertSame(2000, app(Journal::class)->solde(Entite::Asso, $suivant->id));
    }
}
