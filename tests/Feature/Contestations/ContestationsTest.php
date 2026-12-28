<?php

namespace Tests\Feature\Contestations;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Boutique\Boutique;
use App\Domaines\Caisse\Buqueur;
use App\Domaines\Caisse\Produit;
use App\Domaines\Contestations\BuquageDeHarpagsNotification;
use App\Domaines\Contestations\Contestation;
use App\Domaines\Contestations\ContestationRecueNotification;
use App\Domaines\Contestations\ContestationRefusee;
use App\Domaines\Contestations\Contestations;
use App\Domaines\Contestations\ContestationTraiteeNotification;
use App\Domaines\Contestations\StatutContestation;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Permission;
use App\Domaines\Harpags\BuquagesDeService;
use App\Domaines\Pians\Pians;
use App\Domaines\Rgpd\DonneesPersonnelles;
use App\Domaines\Rgpd\ExportDonnees;
use App\Livewire\Contestations\BuquagesDuService;
use App\Livewire\Contestations\Mes;
use App\Livewire\Contestations\Traiter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Contester un buquage (§ 3.12) : le PG ou le zident d'un service demande,
 * le trésorier de l'entité répond, la correction est une contre-écriture.
 */
class ContestationsTest extends TestCase
{
    use RefreshDatabase;

    private Contestations $contestations;

    private Journal $journal;

    private Pians $bar;

    private Pg $serveur;

    private Pg $client;

    private Pg $tresorier;

    private Mouvement $conso;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->contestations = app(Contestations::class);
        $this->journal = app(Journal::class);

        $this->bar = Pians::factory()->create(['nom' => 'bb']);
        $this->serveur = Pg::factory()->create();
        $this->donnerRole($this->serveur, [Permission::Buquer], $this->bar);

        $this->tresorier = Pg::factory()->create();
        $this->donnerRole($this->tresorier, [Permission::Tresorerie])->update(['entite' => Entite::Asso]);

        $this->client = $this->pg();
        $produit = Produit::factory()->create(['pians_id' => $this->bar->id, 'prix_centimes' => 380]);
        $this->conso = app(Buqueur::class)->buquer($this->bar, $this->client, [['id' => $produit->id, 'qte' => 2]], $this->serveur, null, (string) Str::uuid());
    }

    private function pg(): Pg
    {
        $pg = Pg::factory()->create();
        $this->journal->ouvrirCompte(Entite::Asso, $pg->id);
        $this->journal->enregistrer(new NouvelleEcriture(Entite::Asso, $pg->id, TypeMouvement::RechargeCb, 5000, Canal::Prestataire));

        return $pg;
    }

    private function contester(?Pg $par = null, ?Mouvement $m = null, string $motif = 'Je n’ai pris qu’une bière'): Contestation
    {
        $m ??= $this->conso;

        return $this->contestations->contester($par ?? $this->client, $m->entite, $m->id, $motif);
    }

    private function enModeService(Pg $pg): void
    {
        $this->actingAs($pg)->post('/mode/service', ['membre_role_id' => MembreRole::where('pg_id', $pg->id)->value('id')]);
    }

    // --- Contester ------------------------------------------------------------------------------------

    public function test_le_pg_conteste_un_de_ses_buquages_et_le_tresorier_est_prevenu(): void
    {
        $c = $this->contester();

        $this->assertSame(StatutContestation::Ouverte, $c->statut);
        $this->assertSame(760, $c->montant_centimes);
        $this->assertSame($this->serveur->id, $c->operateur_pg_id);
        $this->assertSame($this->bar->id, $c->pians_id);
        $this->assertTrue($c->echeance_le->isBetween(now()->addDays(6), now()->addDays(8)));
        Notification::assertSentTo($this->tresorier, ContestationRecueNotification::class);
        $this->assertDatabaseHas('historique', ['action' => 'contestation.ouverte']);
    }

    public function test_on_ne_conteste_pas_le_buquage_d_un_autre(): void
    {
        $this->expectException(ContestationRefusee::class);
        $this->contester(Pg::factory()->create());
    }

    public function test_un_motif_trop_court_est_refuse(): void
    {
        $this->expectException(ContestationRefusee::class);
        $this->contester(motif: 'non');
    }

    public function test_une_recharge_ne_se_conteste_pas(): void
    {
        $recharge = Mouvement::de(Entite::Asso)->where('pg_id', $this->client->id)->where('type', TypeMouvement::RechargeCb->value)->firstOrFail();

        $this->expectException(ContestationRefusee::class);
        $this->contester(m: $recharge);
    }

    public function test_un_buquage_ne_se_conteste_qu_une_fois(): void
    {
        $this->contester();

        $this->expectException(ContestationRefusee::class);
        $this->contester();
    }

    public function test_un_buquage_trop_ancien_ne_se_conteste_plus(): void
    {
        DB::table('mouvements')->where('id', $this->conso->id)->update(['effectue_le' => now()->subDays(90)]);

        $this->expectException(ContestationRefusee::class);
        $this->contester(m: $this->conso->fresh());
    }

    public function test_un_buquage_deja_annule_ne_se_conteste_plus(): void
    {
        app(Buqueur::class)->annuler($this->conso, $this->serveur);

        $this->expectException(ContestationRefusee::class);
        $this->contester();
    }

    public function test_le_demandeur_retire_sa_contestation_puis_peut_la_refaire(): void
    {
        $c = $this->contester();

        try {
            $this->contestations->retirer(Pg::factory()->create(), $c);
            $this->fail('Seul le demandeur retire.');
        } catch (ContestationRefusee) {
        }

        $this->contestations->retirer($this->client, $c);
        $this->assertSame(StatutContestation::Retiree, $c->statut);
        $this->assertSame(0, $this->contestations->aTraiter(Entite::Asso)->count());

        $this->assertSame(StatutContestation::Ouverte, $this->contester()->statut);
    }

    // --- Le trésorier répond ----------------------------------------------------------------------------

    public function test_accepter_annule_le_buquage_par_contre_ecriture_et_previent_le_pg(): void
    {
        $avant = $this->journal->solde(Entite::Asso, $this->client->id);
        $c = $this->contester();

        $this->contestations->accepter($this->tresorier, $c, 'Désolé !');

        $this->assertSame(StatutContestation::Acceptee, $c->statut);
        $this->assertSame($avant + 760, $this->journal->solde(Entite::Asso, $this->client->id));
        $contre = Mouvement::de(Entite::Asso)->findOrFail($c->contre_ecriture_id);
        $this->assertSame($this->conso->id, $contre->annule_mouvement_id);
        $this->assertSame($this->tresorier->id, $c->traitee_par_pg_id);
        Notification::assertSentTo($this->client, ContestationTraiteeNotification::class);
        $this->assertDatabaseHas('historique', ['action' => 'contestation.acceptee']);
    }

    public function test_accepter_un_buquage_deja_annule_n_ecrit_pas_deux_fois(): void
    {
        $c = $this->contester();
        $contre = app(Buqueur::class)->annuler($this->conso, $this->serveur);

        $solde = $this->journal->solde(Entite::Asso, $this->client->id);
        $this->contestations->accepter($this->tresorier, $c);

        $this->assertSame($solde, $this->journal->solde(Entite::Asso, $this->client->id));
        $this->assertSame($contre->id, $c->contre_ecriture_id);
    }

    public function test_une_contestation_ne_se_decide_qu_une_fois(): void
    {
        $c = $this->contester();
        $this->contestations->accepter($this->tresorier, $c);

        $this->expectException(ContestationRefusee::class);
        $this->contestations->refuser($this->tresorier, $c, 'Trop tard');
    }

    public function test_refuser_exige_une_reponse_puis_se_rouvre(): void
    {
        $c = $this->contester();

        try {
            $this->contestations->refuser($this->tresorier, $c, ' ');
            $this->fail('La réponse est obligatoire.');
        } catch (ContestationRefusee) {
        }

        $this->contestations->refuser($this->tresorier, $c, 'Le ticket de caisse montre deux bières.');
        $this->assertSame(StatutContestation::Refusee, $c->statut);
        Notification::assertSentTo($this->client, ContestationTraiteeNotification::class);

        try {
            $this->contester();
            $this->fail('Un buquage refusé ne se re-conteste pas.');
        } catch (ContestationRefusee) {
        }

        $this->contestations->rouvrir($this->tresorier, $c);
        $this->assertSame(StatutContestation::Ouverte, $c->statut);
        $this->assertNull($c->reponse);
    }

    public function test_seul_le_tresorier_de_l_entite_repond(): void
    {
        $c = $this->contester();

        $simple = Pg::factory()->create();
        $mp = Pg::factory()->create();
        $this->donnerRole($mp, [Permission::Tresorerie])->update(['entite' => Entite::Mp]);

        foreach ([$simple, $mp, $this->client] as $intrus) {
            try {
                $this->contestations->accepter($intrus, $c);
                $this->fail('Interdit.');
            } catch (ContestationRefusee) {
            }
        }
        $this->assertSame(StatutContestation::Ouverte, $c->fresh()->statut);
    }

    public function test_une_contestation_sans_reponse_passee_l_echeance_est_en_retard(): void
    {
        $c = $this->contester();
        $this->assertFalse($c->enRetard());

        $c->update(['echeance_le' => now()->subDay()]);
        $this->assertTrue($c->fresh()->enRetard());

        $this->contestations->refuser($this->tresorier, $c, 'Non');
        $this->assertFalse($c->fresh()->enRetard());
    }

    public function test_les_buquages_contestables_excluent_les_annules_et_les_deja_contestes(): void
    {
        $this->assertCount(1, $this->contestations->buquagesContestables($this->client));

        $this->contester();
        $this->assertCount(0, $this->contestations->buquagesContestables($this->client));
    }

    // --- Zident d'un service ----------------------------------------------------------------------------------

    private function buquageDeHarpags(Pians $service, Pg $cible): Mouvement
    {
        $harpags = Pg::factory()->create();
        $serie = $this->donnerRole($harpags, [Permission::BuquerPourUnService]);
        $serie->update(['entite' => Entite::Asso]);

        return app(BuquagesDeService::class)->buquer($harpags, $serie, $service, $cible, 2500, 'Pull taille M');
    }

    public function test_le_zident_du_service_est_prevenu_et_peut_contester_un_buquage_de_harpags(): void
    {
        $service = Pians::factory()->create(['nom' => 'C-vis', 'a_une_caisse' => false]);
        $zident = Pg::factory()->create();
        $this->donnerRole($zident, [Permission::ContesterPourLeService], $service);
        $pasZident = Pg::factory()->create();
        $this->donnerRole($pasZident, [Permission::Buquer], $service);

        $buquage = $this->buquageDeHarpags($service, $this->client);

        Notification::assertSentTo($zident, BuquageDeHarpagsNotification::class);
        Notification::assertNotSentTo($pasZident, BuquageDeHarpagsNotification::class);

        $c = $this->contester($zident, $buquage, 'Je n’ai commandé aucun pull');
        $this->assertSame($zident->id, $c->demandeur_pg_id);
        $this->assertSame($this->client->id, $c->pg_id);

        try {
            $this->contester($pasZident, $buquage);
            $this->fail('Sans la permission, pas de contestation.');
        } catch (ContestationRefusee) {
        }

        $avant = $this->journal->solde(Entite::Asso, $this->client->id);
        $this->contestations->accepter($this->tresorier, $c, 'Erreur de saisie');
        $this->assertSame($avant + 2500, $this->journal->solde(Entite::Asso, $this->client->id));
        Notification::assertSentTo($zident, ContestationTraiteeNotification::class);
    }

    public function test_un_zident_ne_conteste_pas_un_buquage_d_un_autre_service(): void
    {
        $service = Pians::factory()->create(['a_une_caisse' => false]);
        $autre = Pians::factory()->create(['a_une_caisse' => false]);
        $zident = Pg::factory()->create();
        $this->donnerRole($zident, [Permission::ContesterPourLeService], $autre);

        $this->expectException(ContestationRefusee::class);
        $this->contester($zident, $this->buquageDeHarpags($service, $this->client));
    }

    // --- Écrans -----------------------------------------------------------------------------------------------------

    public function test_l_ecran_du_pg_conteste_et_montre_la_reponse(): void
    {
        $this->actingAs($this->client);

        Livewire::test(Mes::class)
            ->assertSee('Contester')
            ->call('contester', (string) Entite::Asso->value, $this->conso->id)
            ->assertSet('erreur', 'Explique ce qui ne va pas (5 à 300 caractères).')
            ->set('motifs.'.Entite::Asso->value.'-'.$this->conso->id, 'Je n’ai pris qu’une bière')
            ->call('contester', (string) Entite::Asso->value, $this->conso->id)
            ->assertSet('erreur', null);

        $c = Contestation::firstOrFail();
        $this->contestations->refuser($this->tresorier, $c, 'Deux bières sur le ticket.');

        Livewire::test(Mes::class)->assertSee('Deux bières sur le ticket.')->assertSee('Refusée');
    }

    public function test_l_ecran_du_pg_retire_une_contestation(): void
    {
        $c = $this->contester();
        $this->actingAs($this->client);

        Livewire::test(Mes::class)->call('retirer', $c->id)->assertSet('erreur', null);
        $this->assertSame(StatutContestation::Retiree, $c->fresh()->statut);
    }

    public function test_l_ecran_du_tresorier_accepte_refuse_et_rouvre(): void
    {
        $a = $this->contester();
        $this->actingAs($this->tresorier);

        Livewire::test(Traiter::class)
            ->assertSee('1 à traiter')
            ->call('refuser', $a->id)->assertSet('erreur', 'Une réponse est obligatoire pour refuser : le PG la lira.')
            ->set("reponses.{$a->id}", 'Non')->call('refuser', $a->id)->assertSet('erreur', null)
            ->call('rouvrir', $a->id)
            ->call('accepter', $a->id)->assertSet('erreur', null);

        $this->assertSame(StatutContestation::Acceptee, $a->fresh()->statut);
    }

    public function test_l_ecran_du_tresorier_signale_les_retards(): void
    {
        $c = $this->contester();
        $c->update(['echeance_le' => now()->subDays(2)]);
        $this->actingAs($this->tresorier);

        Livewire::test(Traiter::class)->assertSeeHtml('data-test="en-retard"')->assertSee('1 en retard');
    }

    public function test_l_ecran_du_tresorier_est_ferme_aux_autres(): void
    {
        $this->actingAs($this->client);

        Livewire::test(Traiter::class)->assertForbidden();
    }

    public function test_l_ecran_du_zident_liste_et_conteste(): void
    {
        $service = Pians::factory()->create(['nom' => 'C-vis', 'a_une_caisse' => false]);
        $zident = Pg::factory()->create();
        $this->donnerRole($zident, [Permission::ContesterPourLeService], $service);
        $buquage = $this->buquageDeHarpags($service, $this->client);
        $this->enModeService($zident);

        Livewire::test(BuquagesDuService::class)
            ->assertSee('Pull taille M')
            ->set("motifs.{$buquage->id}", 'Je n’ai rien commandé')
            ->call('contester', $buquage->id)
            ->assertSet('erreur', null)
            ->assertSee('Déjà contesté');

        $this->assertSame($zident->id, Contestation::firstOrFail()->demandeur_pg_id);
    }

    public function test_l_ecran_du_zident_liste_et_conteste_aussi_pour_un_service_mp(): void
    {
        // Le journal MP est dans une autre base que `pg` : l'écran doit quand même nommer le PG et le harpag's.
        $service = Pians::factory()->mp()->create(['nom' => 'Gala MP', 'a_une_caisse' => false]);
        $zident = Pg::factory()->create();
        $this->donnerRole($zident, [Permission::ContesterPourLeService], $service);

        $cible = Pg::factory()->create();
        $this->journal->ouvrirCompte(Entite::Mp, $cible->id);
        $this->journal->enregistrer(new NouvelleEcriture(Entite::Mp, $cible->id, TypeMouvement::ApproEspeces, 5000, Canal::Tresorerie));

        $harpags = Pg::factory()->create();
        $serie = $this->donnerRole($harpags, [Permission::BuquerPourUnService]);
        $serie->update(['entite' => Entite::Mp]);
        $buquage = app(BuquagesDeService::class)->buquer($harpags, $serie, $service, $cible, 2500, 'Place de gala');

        $this->enModeService($zident);

        Livewire::test(BuquagesDuService::class)
            ->assertOk()
            ->assertSee('Place de gala')
            ->assertSee($cible->nomAffiche())
            ->assertSee($harpags->nomAffiche())
            ->set("motifs.{$buquage->id}", 'Personne n’a pris cette place')
            ->call('contester', $buquage->id)
            ->assertSet('erreur', null)
            ->assertSee('Déjà contesté');

        $contestation = Contestation::firstOrFail();
        $this->assertSame(Entite::Mp, $contestation->entite);
        $this->assertSame($zident->id, $contestation->demandeur_pg_id);

        $liste = $this->contestations->buquagesDuService($service);
        $this->assertCount(1, $liste);
        $this->assertTrue($liste->first()->deja_conteste);
        $this->assertSame($cible->id, $liste->first()->pg->id);
        $this->assertSame($harpags->id, $liste->first()->operateur->id);
    }

    public function test_l_ecran_du_zident_est_ferme_sans_la_permission(): void
    {
        $this->enModeService($this->serveur);

        Livewire::test(BuquagesDuService::class)->assertForbidden();
    }

    public function test_les_pages_sont_branchees(): void
    {
        $this->actingAs($this->client)->get('/accueil')->assertOk()->assertSee('Mes buquages');
        $this->get('/contestations')->assertOk()->assertSee('Mes buquages')->assertDontSee('prévenu par mail');
        $this->get('/service/contestations')->assertForbidden();

        $this->actingAs($this->tresorier)->get('/service/contestations')->assertOk();
    }

    // --- RGPD ---------------------------------------------------------------------------------------------------------------

    public function test_l_export_du_pg_contient_ses_contestations(): void
    {
        $this->contester();

        $donnees = app(ExportDonnees::class)->pour($this->client);

        $this->assertCount(1, $donnees['contestations']);
        $this->assertSame('Je n’ai pris qu’une bière', $donnees['contestations'][0]['ton_motif']);
    }

    public function test_l_anonymisation_efface_le_motif_libre_mais_garde_la_contestation(): void
    {
        $pg = Pg::factory()->create();
        $buquage = $this->buquageDeHarpags(Pians::factory()->create(['a_une_caisse' => false]), $this->client);
        $c = Contestation::create([
            'entite' => Entite::Asso, 'mouvement_id' => $buquage->id, 'cle_unique' => 'x-1', 'pg_id' => $this->client->id, 'demandeur_pg_id' => $pg->id,
            'montant_centimes' => 2500, 'motif' => 'Machin m’a débité à tort', 'statut' => StatutContestation::Refusee, 'echeance_le' => now(),
        ]);

        app(DonneesPersonnelles::class)->anonymiser($pg, $this->tresorier->id);

        $this->assertSame('Effacé (compte anonymisé)', $c->fresh()->motif);
        $this->assertSame(2500, $c->fresh()->montant_centimes);
    }

    public function test_une_contestation_de_caisse_dit_ce_qui_a_ete_buque(): void
    {
        $c = $this->contester();

        $this->assertStringStartsWith('2 × ', $c->description);
        Livewire::actingAs($this->client)->test(Mes::class)->assertSee($c->description);
    }

    public function test_mes_buquages_montre_les_plus_anciens_avec_voir_plus(): void
    {
        // Avant : seuls les 15 derniers buquages se voyaient, alors qu'on peut
        // contester pendant 60 jours. Le 16e était introuvable.
        $this->travel(-10)->days();
        $ancien = $this->journal->enregistrer(new NouvelleEcriture(Entite::Asso, $this->client->id, TypeMouvement::Conso, -110, Canal::Caisse, $this->serveur->id, $this->bar->id, motif: 'Le buquage ancien'));
        $this->travelBack();
        for ($i = 0; $i < 15; $i++) {
            $this->journal->enregistrer(new NouvelleEcriture(Entite::Asso, $this->client->id, TypeMouvement::Conso, -100, Canal::Caisse, $this->serveur->id, $this->bar->id));
        }

        Livewire::actingAs($this->client)->test(Mes::class)
            ->assertDontSee('Le buquage ancien')
            ->assertSeeHtml('data-test="voir-plus"')
            ->call('voirPlus')
            ->assertSee('Le buquage ancien')
            ->assertDontSeeHtml('data-test="voir-plus"')
            ->set('motifs.1-'.$ancien->id, 'Je n’étais pas là ce soir-là')
            ->call('contester', '1', $ancien->id)
            ->assertSet('erreur', null);
        $this->assertDatabaseHas('contestations', ['mouvement_id' => $ancien->id]);
    }

    public function test_mes_buquages_dit_ce_qui_a_ete_buque(): void
    {
        $ligne = $this->conso->lignes()->first();

        Livewire::actingAs($this->client)->test(Mes::class)->assertSee('2 × '.$ligne->libelle);
    }

    public function test_un_tresorier_n_accepte_pas_la_contestation_de_son_propre_buquage(): void
    {
        // Sinon il se rembourse tout seul : « jamais sur son propre compte »,
        // comme pour une annulation depuis l'historique des comptes.
        $this->journal->ouvrirCompte(Entite::Asso, $this->tresorier->id);
        $this->journal->enregistrer(new NouvelleEcriture(Entite::Asso, $this->tresorier->id, TypeMouvement::ApproEspeces, 2000, Canal::Tresorerie));
        $produit = Produit::factory()->create(['pians_id' => $this->bar->id, 'prix_centimes' => 500]);
        $sienne = app(Buqueur::class)->buquer($this->bar, $this->tresorier, [['id' => $produit->id, 'qte' => 1]], $this->serveur, null, (string) Str::uuid());
        $c = $this->contester($this->tresorier, $sienne);

        try {
            $this->contestations->accepter($this->tresorier, $c);
            $this->fail('Le trésorier a accepté sa propre contestation.');
        } catch (ContestationRefusee $e) {
            $this->assertStringContainsString('propre compte', $e->getMessage());
        }
        $this->assertSame(1500, $this->journal->solde(Entite::Asso, $this->tresorier->id));
        $this->assertSame(StatutContestation::Ouverte, $c->fresh()->statut);

        // Un autre trésorier du compte peut l'accepter.
        $autre = Pg::factory()->create();
        $this->donnerRole($autre, [Permission::Tresorerie])->update(['entite' => Entite::Asso]);
        $this->contestations->accepter($autre, $c);
        $this->assertSame(2000, $this->journal->solde(Entite::Asso, $this->tresorier->id));
    }

    public function test_une_commande_en_cours_s_annule_par_la_commande_pas_par_la_contestation(): void
    {
        $cvis = Pians::factory()->create(['nom' => 'C-vis', 'a_une_caisse' => false, 'boutique' => true]);
        $gerant = Pg::factory()->create();
        $this->donnerRole($gerant, [Permission::GererBoutique], $cvis, true);
        $boutique = app(Boutique::class);
        $polo = $boutique->enregistrerArticle($cvis, $gerant, ['nom' => 'Polo', 'prix_centimes' => 2500, 'stock' => 5]);
        $commande = $boutique->commander($this->client, [['article_id' => $polo->id, 'qte' => 1]], (string) Str::uuid());
        $avant = $this->journal->solde(Entite::Asso, $this->client->id);
        $c = $this->contester(m: $commande->buquage());

        // Accepter remboursait sans arrêter la commande : elle ne s'annulait plus et son stock ne revenait jamais.
        try {
            $this->contestations->accepter($this->tresorier, $c);
            $this->fail('Commande remboursée alors qu’elle continue.');
        } catch (ContestationRefusee $e) {
            $this->assertStringContainsString('annule la commande', $e->getMessage());
        }
        $this->assertSame(StatutContestation::Ouverte, $c->refresh()->statut);
        $this->assertSame($avant, $this->journal->solde(Entite::Asso, $this->client->id));

        $boutique->annuler($commande, $gerant, 'Contestée');
        $this->contestations->accepter($this->tresorier, $c);
        $this->assertSame($avant + 2500, $this->journal->solde(Entite::Asso, $this->client->id));
        $this->assertSame(5, $polo->refresh()->stock);
    }

    public function test_mes_buquages_montre_tous_les_mouvements_des_deux_comptes(): void
    {
        // Avant : seuls les buquages encore contestables. Ni recharge, ni buquage ancien ou annulé.
        $this->travel(-200)->days();
        $vieux = $this->journal->enregistrer(new NouvelleEcriture(Entite::Asso, $this->client->id, TypeMouvement::Conso, -110, Canal::Caisse, $this->serveur->id, $this->bar->id, motif: 'Buquage de l’an dernier'));
        $this->travelBack();
        $annule = $this->journal->enregistrer(new NouvelleEcriture(Entite::Asso, $this->client->id, TypeMouvement::Conso, -120, Canal::Caisse, $this->serveur->id, $this->bar->id, motif: 'Buqué par erreur'));
        $this->journal->annuler($annule, Canal::Tresorerie, null, 'Rendu');
        $this->journal->ouvrirCompte(Entite::Mp, $this->client->id);
        $this->journal->enregistrer(new NouvelleEcriture(Entite::Mp, $this->client->id, TypeMouvement::ApproEspeces, 700, Canal::Tresorerie, motif: 'Appro au MP'));

        $ecran = Livewire::actingAs($this->client)->test(Mes::class)
            ->assertSee('Buquage de l’an dernier')->assertSee('Recharge CB')->assertSee('Buqué par erreur')
            ->assertSee('Rendu')->assertSee('Appro au MP')->assertSeeHtml('data-test="annule"');
        // Seule la conso du jour se conteste encore.
        $this->assertSame(1, substr_count($ecran->html(), 'data-test="contester"'));

        $this->contester();
        $this->assertSame(0, substr_count(Livewire::actingAs($this->client)->test(Mes::class)->html(), 'data-test="contester"'));
    }
}
