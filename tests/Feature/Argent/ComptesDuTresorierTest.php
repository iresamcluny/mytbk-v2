<?php

namespace Tests\Feature\Argent;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\GestionComptes;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\AnnulationsDuTresorier;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\ComptesDuTresorier;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Exceptions\OperationRefusee;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Commandes\Commande;
use App\Domaines\Commandes\StatutCommande;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Permission;
use App\Domaines\Droits\Role;
use App\Domaines\Notifications\Avis;
use App\Domaines\Pians\Pians;
use App\Livewire\Argent\Comptes;
use App\Livewire\Argent\HistoriqueDesComptes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Le trésorier voit tous les comptes de son entité, les zk, et annule une ligne
 * de leur historique (ce que faisaient les harpag's dans l'ancien Buqueur).
 */
class ComptesDuTresorierTest extends TestCase
{
    use RefreshDatabase;

    private Journal $journal;

    private Pg $tresorier;

    private Role $role;

    protected function setUp(): void
    {
        parent::setUp();
        $this->journal = app(Journal::class);
        $this->tresorier = Pg::factory()->create();
        $this->role = $this->donnerRole($this->tresorier, [Permission::Tresorerie, Permission::RechargerALAncienne]);
        $this->role->update(['entite' => Entite::Asso]);
    }

    private function pg(int $solde, array $attributs = []): Pg
    {
        $pg = Pg::factory()->create($attributs);
        $this->journal->ouvrirCompte(Entite::Asso, $pg->id);
        if ($solde !== 0) {
            $this->journal->enregistrer(new NouvelleEcriture(Entite::Asso, $pg->id, TypeMouvement::Ajustement, $solde, Canal::Tresorerie, autoriserSousLeDecouvert: true));
        }

        return $pg;
    }

    private function enModeService(): void
    {
        $this->enService($this->tresorier);
    }

    private function enService(Pg $pg): void
    {
        $this->actingAs($pg)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $pg->id)->value('id')]);
    }

    public function test_la_liste_filtre_negats_et_posits_et_fait_le_total(): void
    {
        $negat = $this->pg(-700);
        $posit = $this->pg(1500);
        $comptes = app(ComptesDuTresorier::class);

        $this->assertCount(2, $comptes->liste(Entite::Asso));
        $this->assertSame([$negat->id], $comptes->liste(Entite::Asso, filtre: 'negatifs')->map(fn ($l) => $l['pg']->id)->all());
        $this->assertSame([$posit->id], $comptes->liste(Entite::Asso, filtre: 'positifs')->map(fn ($l) => $l['pg']->id)->all());
        $this->assertSame(800, $comptes->liste(Entite::Asso)->sum('solde'));
        $this->assertStringContainsString('"-7,00"', $comptes->csv($comptes->liste(Entite::Asso), Entite::Asso));
    }

    public function test_les_comptes_archives_se_filtrent_avec_ce_qu_il_leur_reste(): void
    {
        $archive = $this->pg(900, ['etat' => EtatCompte::Archive]);
        $doit = $this->pg(-200, ['etat' => EtatCompte::Archive]);
        $solde = $this->pg(0, ['etat' => EtatCompte::Archive]);
        $this->pg(500);
        $ids = fn (string $filtre) => app(ComptesDuTresorier::class)->liste(Entite::Asso, filtre: $filtre, etat: EtatCompte::Archive)->map(fn ($l) => $l['pg']->id)->sort()->values()->all();

        $this->assertSame([$archive->id, $doit->id, $solde->id], $ids('tous'));
        $this->assertSame([$archive->id, $doit->id], $ids('non_soldes'));
        $this->enModeService();

        Livewire::withQueryParams(['etat' => 'archive', 'filtre' => 'non_soldes'])->test(Comptes::class)
            ->assertViewHas('nombre', 2)
            ->assertViewHas('total', 700)
            ->assertDontSee(route('admin.pg.fiche', $archive));
    }

    public function test_les_listes_de_proms_et_de_tabagns_sont_courtes_et_rangees(): void
    {
        foreach ([['225', 'Li'], ['224', 'Cl'], ['225', 'Cl'], ['225', 'Cl'], [null, null]] as [$promo, $tbk]) {
            $this->pg(0, ['promo' => $promo, 'tbk' => $tbk]);
        }
        Pg::factory()->create(['promo' => '199', 'tbk' => 'Bo']); // pas de compte Asso

        $lus = 0;
        Pg::retrieved(function () use (&$lus) {
            $lus++;
        });

        $this->assertSame(['promos' => ['224', '225'], 'tbks' => ['Cl', 'Li']], app(ComptesDuTresorier::class)->filtres(Entite::Asso));
        $this->assertSame(0, $lus);
    }

    public function test_zk_et_dzk_les_pg_coches(): void
    {
        $a = $this->pg(-700);
        $b = $this->pg(100);
        $desactive = $this->pg(0, ['etat' => EtatCompte::Desactive]);
        $this->enModeService();

        Livewire::test(Comptes::class)
            ->set('choisis', [(string) $a->id, (string) $desactive->id])
            ->set('motif', 'Negat’ss')
            ->call('zker')
            ->assertSet('erreur', null);

        $this->assertSame([Entite::Asso], $a->fresh()->comptesZk(), 'Le trésorier Asso ne touche pas au compte MP.');
        $this->assertSame([], $b->fresh()->comptesZk());
        $this->assertSame([], $desactive->fresh()->comptesZk());

        Livewire::test(Comptes::class)->set('choisis', [(string) $a->id])->call('dezker')->assertSet('erreur', 'Un motif est obligatoire (100 caractères au plus).');
        Livewire::test(Comptes::class)->set('choisis', [(string) $a->id])->set('motif', 'Réglé')->call('dezker');
        $this->assertSame([], $a->fresh()->comptesZk());
    }

    public function test_dzk_le_compte_asso_laisse_le_zk_mp(): void
    {
        $a = $this->pg(0, ['zk_asso' => true, 'zk_mp' => true, 'motif_zk_mp' => 'Trésorier MP']);

        $this->assertSame(1, app(ComptesDuTresorier::class)->zker($this->tresorier, Entite::Asso, [$a->id], false, 'Réglé'));

        $this->assertSame([Entite::Mp], $a->fresh()->comptesZk());
        $this->assertSame('Trésorier MP', $a->fresh()->motifZk(Entite::Mp));
    }

    public function test_annuler_une_ligne_par_contre_ecriture(): void
    {
        $pg = $this->pg(0);
        $recharge = $this->journal->enregistrer(new NouvelleEcriture(Entite::Asso, $pg->id, TypeMouvement::ApproEspeces, 2000, Canal::Tresorerie));
        $service = $this->journal->enregistrer(new NouvelleEcriture(Entite::Asso, $pg->id, TypeMouvement::BuquageService, -500, Canal::Harpags));
        $this->enModeService();

        foreach ([$service, $recharge] as $m) {
            Livewire::test(HistoriqueDesComptes::class)->call('choisirPg', $pg->id)
                ->call('preparer', $m->id)->set('motif', 'Erreur')->call('annuler')->assertSet('erreur', null);
        }

        $this->assertSame(0, $this->journal->solde(Entite::Asso, $pg->id));
        $this->assertSame(2, Mouvement::de(Entite::Asso)->where('type', TypeMouvement::Annulation->value)->count());
        $this->assertSame([], $this->journal->ecarts(Entite::Asso));
    }

    public function test_l_historique_cherche_les_commandes_en_cours_en_une_fois(): void
    {
        $bar = Pians::factory()->create();
        $pg = $this->pg(5000);
        $buquages = collect(range(1, 4))->map(fn () => $this->journal->enregistrer(new NouvelleEcriture(
            Entite::Asso, $pg->id, TypeMouvement::Conso, -100, Canal::Caisse, piansId: $bar->id,
        )));
        foreach ([[$buquages[1], StatutCommande::AFaire], [$buquages[2], StatutCommande::Retiree]] as $i => [$m, $statut]) {
            Commande::create([
                'uuid' => (string) Str::uuid(), 'pians_id' => $bar->id, 'jour' => now()->toDateString(), 'numero' => $i + 1, 'ticket' => 'B-'.($i + 1),
                'pg_id' => $pg->id, 'pris_par_pg_id' => $this->tresorier->id, 'entite' => Entite::Asso, 'mouvement_id' => $m->id,
                'statut' => $statut, 'montant_centimes' => 100, 'prise_le' => now(),
            ]);
        }

        $lectures = 0;
        DB::listen(function ($q) use (&$lectures) {
            $lectures += preg_match('/from [`"](boutique_)?commandes[`"]/', $q->sql);
        });
        $historique = app(AnnulationsDuTresorier::class)->historique(Entite::Asso, $pg->id)->keyBy(fn ($l) => $l['mouvement']->id);

        $this->assertSame(2, $lectures);
        $this->assertNull($historique[$buquages[0]->id]['empechement']);
        $this->assertStringContainsString('annule la commande elle-même', $historique[$buquages[1]->id]['empechement']);
        $this->assertNull($historique[$buquages[2]->id]['empechement']);

        $this->expectExceptionMessage('annule la commande elle-même');
        app(AnnulationsDuTresorier::class)->annuler($this->tresorier, $buquages[1], 'Erreur');
    }

    public function test_annulations_refusees(): void
    {
        $annulations = app(AnnulationsDuTresorier::class);
        $pg = $this->pg(1000);
        $enLigne = $this->journal->enregistrer(new NouvelleEcriture(Entite::Asso, $pg->id, TypeMouvement::RechargeCb, 1000, Canal::Prestataire));
        $mien = $this->pg(0);
        $this->journal->ouvrirCompte(Entite::Asso, $this->tresorier->id);
        $surMoi = $this->journal->enregistrer(new NouvelleEcriture(Entite::Asso, $this->tresorier->id, TypeMouvement::BuquageService, -100, Canal::Harpags));
        $autre = $this->journal->enregistrer(new NouvelleEcriture(Entite::Asso, $mien->id, TypeMouvement::BuquageService, -100, Canal::Harpags));

        foreach ([
            [$this->tresorier, $enLigne, 'Erreur', 'HelloAsso'],
            [$this->tresorier, $surMoi, 'Erreur', 'ton propre compte'],
            [$this->tresorier, $autre, ' ', 'pourquoi'],
            [Pg::factory()->create(), $autre, 'Erreur', 'trésorier'],
        ] as [$auteur, $m, $motif, $message]) {
            try {
                $annulations->annuler($auteur, $m, $motif);
                $this->fail("Aurait dû être refusé : $message");
            } catch (OperationRefusee $e) {
                $this->assertStringContainsString($message, $e->getMessage());
            }
        }
        $this->assertSame(0, Mouvement::de(Entite::Asso)->where('type', TypeMouvement::Annulation->value)->count());
    }

    public function test_les_ecrans_sont_reserves_au_tresorier(): void
    {
        $this->enModeService();
        $this->get(route('service.comptes'))->assertOk();
        $this->get(route('service.comptes.historique'))->assertOk();
        $this->get(route('service.tableau'))->assertSee(route('service.comptes'));

        $autre = Pg::factory()->create();
        $this->donnerRole($autre, [Permission::VoirNegatss]);
        $this->enService($autre);
        $this->get(route('service.comptes'))->assertForbidden();
        $this->get(route('service.comptes.historique'))->assertForbidden();
    }

    public function test_le_pg_est_prevenu_de_son_zk_et_de_son_dzk(): void
    {
        $a = $this->pg(-700);
        $this->enModeService();
        Notification::fake();

        Livewire::test(Comptes::class)->set('choisis', [(string) $a->id])->set('motif', 'Negat’ss')->call('zker');
        Notification::assertSentTo($a, Avis::class, fn (Avis $avis) => $avis->titre === 'Ton compte Asso est bloqué (ZK)' && str_contains($avis->texte, 'Negat’ss'));

        Livewire::test(Comptes::class)->set('choisis', [(string) $a->id])->set('motif', 'Réglé')->call('dezker');
        Notification::assertSentTo($a, Avis::class, fn (Avis $avis) => $avis->titre === 'Ton compte Asso est débloqué');
    }

    public function test_un_pg_qui_se_bloque_lui_meme_n_est_pas_prevenu(): void
    {
        $a = $this->pg(0);
        Notification::fake();

        app(GestionComptes::class)->seBloquer($a, Entite::Asso);

        Notification::assertNothingSent();
    }
}
