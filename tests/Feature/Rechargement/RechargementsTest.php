<?php

namespace Tests\Feature\Rechargement;

use App\Domaines\Annuaire\BlocageNegatss;
use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Exceptions\OperationRefusee;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Droits\Permission;
use App\Domaines\Historique\Historique;
use App\Domaines\Rechargement\ModeRechargement;
use App\Domaines\Rechargement\PaiementEnLigne;
use App\Domaines\Rechargement\Rechargements;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RechargementsTest extends TestCase
{
    use RefreshDatabase;

    private function client(int $solde = 0, Entite $entite = Entite::Asso): Pg
    {
        $pg = Pg::factory()->create();
        $journal = app(Journal::class);
        $journal->ouvrirCompte($entite, $pg->id);
        if ($solde !== 0) {
            $journal->enregistrer(new NouvelleEcriture($entite, $pg->id, TypeMouvement::Ajustement, $solde, Canal::Tresorerie, autoriserSousLeDecouvert: true));
        }

        return $pg;
    }

    private function harpag(array $permissions = [Permission::FaireRechargementsManuels]): Pg
    {
        $pg = Pg::factory()->create();
        $this->donnerRole($pg, $permissions);

        return $pg;
    }

    public function test_un_cheque_credite_le_compte_avec_sa_trace(): void
    {
        $client = $this->client();
        $harpag = $this->harpag();

        $m = app(Rechargements::class)->saisir($harpag, $client, Entite::Asso, ModeRechargement::Cheque, 2000, 'n° 0123456');

        $this->assertSame(TypeMouvement::ApproCheque, $m->type);
        $this->assertSame(2000, app(Journal::class)->solde(Entite::Asso, $client->id));
        $this->assertSame($harpag->id, $m->operateur_pg_id);
        $this->assertSame(Canal::Harpags, $m->canal);
        $this->assertStringContainsString('n° 0123456', $m->motif);
        $this->assertSame('rechargement.fait', Historique::latest('id')->first()->action);
    }

    public function test_sans_la_permission_c_est_refuse(): void
    {
        $client = $this->client();

        $this->expectException(OperationRefusee::class);
        app(Rechargements::class)->saisir($this->harpag([Permission::Buquer]), $client, Entite::Asso, ModeRechargement::Liquide, 500);
    }

    public function test_reference_obligatoire_pour_cheque_et_virement(): void
    {
        $client = $this->client();
        foreach ([ModeRechargement::Cheque, ModeRechargement::Virement] as $mode) {
            try {
                app(Rechargements::class)->saisir($this->harpag(), $client, Entite::Asso, $mode, 500);
                $this->fail('La référence aurait dû être exigée.');
            } catch (OperationRefusee) {
                $this->assertSame(0, app(Journal::class)->solde(Entite::Asso, $client->id));
            }
        }
    }

    public function test_pas_de_cb_ni_de_cheque_sur_le_compte_mp_mais_liquide_avec_son_droit(): void
    {
        $client = $this->client(0, Entite::Mp);
        $service = app(Rechargements::class);

        foreach ([ModeRechargement::CbHarpags, ModeRechargement::Cheque, ModeRechargement::Virement] as $mode) {
            try {
                $service->saisir($this->harpag(), $client, Entite::Mp, $mode, 500, 'ref');
                $this->fail("{$mode->value} ne doit pas passer sur le compte MP.");
            } catch (OperationRefusee) {
            }
        }

        try {
            $service->saisir($this->harpag(), $client, Entite::Mp, ModeRechargement::Liquide, 500);
            $this->fail('Il faut aussi ApproLiquideMp.');
        } catch (OperationRefusee) {
        }

        $service->saisir($this->harpag([Permission::FaireRechargementsManuels, Permission::ApproLiquideMp]), $client, Entite::Mp, ModeRechargement::Liquide, 500);
        $this->assertSame(500, app(Journal::class)->solde(Entite::Mp, $client->id));
    }

    public function test_cb_chez_les_harpags_ecrit_une_recharge_cb(): void
    {
        $m = app(Rechargements::class)->saisir($this->harpag(), $this->client(), Entite::Asso, ModeRechargement::CbHarpags, 1500);

        $this->assertSame(TypeMouvement::RechargeCb, $m->type);
    }

    public function test_un_montant_nul_ou_negatif_est_refuse(): void
    {
        $this->expectException(OperationRefusee::class);
        app(Rechargements::class)->saisir($this->harpag(), $this->client(), Entite::Asso, ModeRechargement::Liquide, 0);
    }

    public function test_un_rechargement_se_defait_par_contre_ecriture(): void
    {
        $client = $this->client();
        $m = app(Rechargements::class)->saisir($this->harpag(), $client, Entite::Asso, ModeRechargement::Liquide, 1000);

        app(Journal::class)->annuler($m, Canal::Harpags, null, 'erreur de saisie');

        $this->assertSame(0, app(Journal::class)->solde(Entite::Asso, $client->id));
    }

    public function test_le_paiement_en_ligne_est_rejouable_sans_doublon(): void
    {
        $client = $this->client();
        $service = app(Rechargements::class);

        $a = $service->crediterPaiementEnLigne($client, 3000, 'HA-42');
        $b = $service->crediterPaiementEnLigne($client, 3000, 'HA-42');

        $this->assertSame($a->id, $b->id);
        $this->assertSame(3000, app(Journal::class)->solde(Entite::Asso, $client->id));
        $this->assertSame(Canal::Prestataire, $a->canal);
        $this->assertNull($a->operateur_pg_id);
    }

    public function test_le_paiement_en_ligne_n_est_pas_encore_ouvert(): void
    {
        $this->expectException(OperationRefusee::class);
        app(PaiementEnLigne::class)->demarrer(1, 1000);
    }

    public function test_le_rechargement_leve_le_blocage_automatique_des_negatss(): void
    {
        $client = $this->client(-500);
        app(BlocageNegatss::class)->appliquer();
        $this->assertSame(EtatCompte::Bloque, $client->fresh()->etat);

        // Recharge insuffisante : toujours bloqué.
        app(Rechargements::class)->saisir($this->harpag(), $client, Entite::Asso, ModeRechargement::Liquide, 200);
        $this->assertSame(EtatCompte::Bloque, $client->fresh()->etat);

        app(Rechargements::class)->saisir($this->harpag(), $client, Entite::Asso, ModeRechargement::Liquide, 1000);
        $this->assertSame(EtatCompte::Actif, $client->fresh()->etat);
    }
}
