<?php

namespace Tests\Feature\Argent;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Exceptions\OperationRefusee;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\MoyenDeRechargement;
use App\Domaines\Argent\Rechargements;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Droits\Permission;
use App\Domaines\Historique\Historique;
use App\Domaines\Reglages\Reglages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Rechargement « à l'ancienne » : liquide, chèque, virement, CB des harpag's (§ 3.2).
 */
class RechargementsTest extends TestCase
{
    use RefreshDatabase;

    private Pg $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = Pg::factory()->create();
        app(Journal::class)->ouvrirCompte(Entite::Asso, $this->client->id);
        app(Journal::class)->ouvrirCompte(Entite::Mp, $this->client->id);
    }

    private function tresorier(array $permissions = [Permission::RechargerALAncienne]): Pg
    {
        $pg = Pg::factory()->create();
        $this->donnerRole($pg, $permissions);

        return $pg;
    }

    private function solde(Entite $entite = Entite::Asso): int
    {
        return app(Journal::class)->solde($entite, $this->client->id);
    }

    public function test_chaque_moyen_credite_le_compte_au_nom_de_celui_qui_l_a_fait(): void
    {
        $auteur = $this->tresorier();

        $m = app(Rechargements::class)->crediter($auteur, $this->client, Entite::Asso, MoyenDeRechargement::Cheque, 2000, 'n° 1234567');
        $this->assertSame(TypeMouvement::ApproCheque, $m->type);
        $this->assertSame($auteur->id, $m->operateur_pg_id);
        $this->assertSame('Chèque : n° 1234567', $m->motif);

        $v = app(Rechargements::class)->crediter($auteur, $this->client, Entite::Asso, MoyenDeRechargement::Virement, 1000, 'virement du 12/12');
        $this->assertSame(TypeMouvement::ApproVirement, $v->type);

        $l = app(Rechargements::class)->crediter($auteur, $this->client, Entite::Asso, MoyenDeRechargement::Liquide, 500);
        $this->assertSame(TypeMouvement::ApproEspeces, $l->type);

        $c = app(Rechargements::class)->crediter($auteur, $this->client, Entite::Asso, MoyenDeRechargement::CbHarpags, 1500);
        $this->assertSame(TypeMouvement::RechargeCb, $c->type);
        $this->assertSame(Canal::Harpags, $c->canal);

        $this->assertSame(5000, $this->solde());
        $this->assertTrue(Historique::query()->where('action', 'rechargement.ancienne')->exists());
    }

    public function test_sans_la_permission_rien_n_est_credite(): void
    {
        $serveur = $this->tresorier([Permission::Buquer]);

        $this->expectException(OperationRefusee::class);
        try {
            app(Rechargements::class)->crediter($serveur, $this->client, Entite::Asso, MoyenDeRechargement::Liquide, 1000);
        } finally {
            $this->assertSame(0, $this->solde());
        }
    }

    public function test_le_compte_mp_ne_se_recharge_qu_en_liquide(): void
    {
        $auteur = $this->tresorier();

        foreach ([MoyenDeRechargement::Cheque, MoyenDeRechargement::Virement, MoyenDeRechargement::CbHarpags] as $moyen) {
            try {
                app(Rechargements::class)->crediter($auteur, $this->client, Entite::Mp, $moyen, 1000);
                $this->fail('Seul le liquide recharge le compte MP.');
            } catch (OperationRefusee) {
                $this->assertSame(0, $this->solde(Entite::Mp));
            }
        }

        app(Rechargements::class)->crediter($auteur, $this->client, Entite::Mp, MoyenDeRechargement::Liquide, 1000);
        $this->assertSame(1000, $this->solde(Entite::Mp));
    }

    public function test_la_permission_appro_liquide_mp_suffit_pour_le_liquide_mp_seulement(): void
    {
        $mp = $this->tresorier([Permission::ApproLiquideMp]);

        app(Rechargements::class)->crediter($mp, $this->client, Entite::Mp, MoyenDeRechargement::Liquide, 1000);
        $this->assertSame(1000, $this->solde(Entite::Mp));

        $this->expectException(OperationRefusee::class);
        app(Rechargements::class)->crediter($mp, $this->client, Entite::Asso, MoyenDeRechargement::Liquide, 1000);
    }

    public function test_les_bornes_de_montant_sont_des_reglages(): void
    {
        $auteur = $this->tresorier();
        $r = app(Rechargements::class);

        foreach ([499, 20001, 0, -500] as $montant) {
            try {
                $r->crediter($auteur, $this->client, Entite::Asso, MoyenDeRechargement::Liquide, $montant);
                $this->fail("$montant doit être refusé.");
            } catch (OperationRefusee) {
                $this->assertSame(0, $this->solde());
            }
        }

        Reglages::definir('rechargement.montant_max_centimes', 50000, null);
        $r->crediter($auteur, $this->client, Entite::Asso, MoyenDeRechargement::Liquide, 30000);
        $this->assertSame(30000, $this->solde());
    }

    public function test_un_pg_sans_compte_dans_l_entite_est_refuse_et_un_double_envoi_ne_credite_qu_une_fois(): void
    {
        $auteur = $this->tresorier();
        $sansCompte = Pg::factory()->create();

        try {
            app(Rechargements::class)->crediter($auteur, $sansCompte, Entite::Asso, MoyenDeRechargement::Liquide, 1000);
            $this->fail('Pas de compte : refusé.');
        } catch (OperationRefusee) {
        }

        $uuid = (string) Str::uuid();
        app(Rechargements::class)->crediter($auteur, $this->client, Entite::Asso, MoyenDeRechargement::Liquide, 1000, null, $uuid);
        app(Rechargements::class)->crediter($auteur, $this->client, Entite::Asso, MoyenDeRechargement::Liquide, 1000, null, $uuid);
        $this->assertSame(1000, $this->solde());
    }

    public function test_un_rechargement_s_annule_par_contre_ecriture(): void
    {
        $auteur = $this->tresorier();
        $m = app(Rechargements::class)->crediter($auteur, $this->client, Entite::Asso, MoyenDeRechargement::Cheque, 2000, 'n° 1');

        app(Journal::class)->annuler($m, Canal::Tresorerie, $auteur->id, 'Chèque refusé');

        $this->assertSame(0, $this->solde());
    }

    public function test_la_permission_est_delegable_et_rangee_dans_la_section_argent(): void
    {
        $this->assertTrue(Permission::RechargerALAncienne->delegable());
        $this->assertSame('Argent', Permission::RechargerALAncienne->section());
    }
}
