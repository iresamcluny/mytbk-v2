<?php

namespace Tests\Feature\Argent;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\EnvoiEntrePg;
use App\Domaines\Argent\EnvoisEntrePg;
use App\Domaines\Argent\Exceptions\OperationRefusee;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Droits\Permission;
use App\Domaines\Historique\Historique;
use App\Domaines\Notifications\Avis;
use App\Domaines\Reglages\Reglages;
use App\Domaines\Rgpd\DonneesPersonnelles;
use App\Domaines\Rgpd\ExportDonnees;
use App\Livewire\Argent\EnvoyerAUnPg;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Envoyer de l'argent à un autre PG (§ 3.9) : même compte, jamais en négatif,
 * confirmé par le mot de passe, annulé seulement par le trésorier.
 */
class EnvoisEntrePgTest extends TestCase
{
    use RefreshDatabase;

    private Pg $expediteur;

    private Pg $destinataire;

    protected function setUp(): void
    {
        parent::setUp();
        $this->expediteur = Pg::factory()->create(['buque' => 'Pichet']);
        $this->destinataire = Pg::factory()->create(['buque' => 'Gourde']);
        foreach ([$this->expediteur, $this->destinataire] as $pg) {
            app(Journal::class)->ouvrirCompte(Entite::Asso, $pg->id);
        }
        $this->crediter($this->expediteur, 2000);
    }

    private function crediter(Pg $pg, int $centimes, Entite $entite = Entite::Asso, TypeMouvement $type = TypeMouvement::Ajustement): void
    {
        app(Journal::class)->enregistrer(new NouvelleEcriture(entite: $entite, pgId: $pg->id, type: $type, montantCentimes: $centimes, canal: Canal::Tresorerie));
    }

    private function solde(Pg $pg, Entite $entite = Entite::Asso): ?int
    {
        return app(Journal::class)->solde($entite, $pg->id);
    }

    private function envoyer(int $centimes, string $motDePasse = 'password', ?string $uuid = null, ?Pg $destinataire = null, Entite $entite = Entite::Asso, ?string $motif = null): EnvoiEntrePg
    {
        return app(EnvoisEntrePg::class)->envoyer($this->expediteur->fresh(), ($destinataire ?? $this->destinataire)->fresh(), $entite, $centimes, $motDePasse, $motif, $uuid ?? (string) Str::uuid());
    }

    /** L'envoi est refusé, et aucun solde ne bouge. */
    private function assertRefuse(callable $envoi, ?string $message = null): void
    {
        $avant = [$this->solde($this->expediteur), $this->solde($this->destinataire)];
        try {
            $envoi();
            $this->fail('L’envoi aurait dû être refusé.');
        } catch (OperationRefusee $e) {
            if ($message) {
                $this->assertStringContainsString($message, $e->getMessage());
            }
        }
        $this->assertSame($avant, [$this->solde($this->expediteur), $this->solde($this->destinataire)]);
        $this->assertSame(0, EnvoiEntrePg::de(Entite::Asso)->count());
    }

    public function test_un_envoi_debite_l_un_et_credite_l_autre_en_deux_mouvements_lies(): void
    {
        $envoi = $this->envoyer(750, motif: 'La pizza');

        $this->assertSame(1250, $this->solde($this->expediteur));
        $this->assertSame(750, $this->solde($this->destinataire));

        $debit = Mouvement::de(Entite::Asso)->findOrFail($envoi->debit_mouvement_id);
        $credit = Mouvement::de(Entite::Asso)->findOrFail($envoi->credit_mouvement_id);
        $this->assertSame([TypeMouvement::Envoi, -750, $this->expediteur->id], [$debit->type, $debit->montant_centimes, $debit->pg_id]);
        $this->assertSame([TypeMouvement::Envoi, 750, $this->destinataire->id], [$credit->type, $credit->montant_centimes, $credit->pg_id]);
        $this->assertSame($envoi->uuid, $debit->lien_uuid);
        $this->assertSame($envoi->uuid, $credit->lien_uuid);
        // Les mouvements ne nomment personne : les noms et le motif sont dans l'envoi.
        $this->assertStringNotContainsString('Gourde', (string) $debit->motif);
        $this->assertSame('La pizza', $envoi->motif);

        $this->assertSame([], app(Journal::class)->ecarts(Entite::Asso));
        $this->assertTrue(Historique::query()->where('action', 'argent.envoi')->where('auteur_pg_id', $this->expediteur->id)->exists());
    }

    public function test_jamais_de_negatif_meme_dans_le_decouvert_autorise(): void
    {
        $this->assertRefuse(fn () => $this->envoyer(2001), 'jamais te mettre en négatif');

        // Le journal le refuse aussi, sans passer par les vérifications de l'écran.
        $this->expectException(OperationRefusee::class);
        app(Journal::class)->envoyer(Entite::Asso, $this->expediteur->id, $this->destinataire->id, 2001);
    }

    public function test_tout_le_solde_peut_partir_sans_plafond(): void
    {
        $this->crediter($this->expediteur, 1_000_000);
        $this->envoyer(1_002_000);

        $this->assertSame(0, $this->solde($this->expediteur));
        $this->assertSame(1_002_000, $this->solde($this->destinataire));
    }

    public function test_seulement_sur_le_meme_compte(): void
    {
        // Le destinataire n'a pas de compte MP, l'expéditeur si.
        app(Journal::class)->ouvrirCompte(Entite::Mp, $this->expediteur->id);
        $this->crediter($this->expediteur, 1000, Entite::Mp);

        $this->assertRefuse(fn () => $this->envoyer(500, entite: Entite::Mp), 'pas de compte MP');
        $this->assertSame(1000, $this->solde($this->expediteur, Entite::Mp));
    }

    public function test_un_mot_de_passe_faux_n_envoie_rien_et_trop_d_essais_bloquent(): void
    {
        $this->assertRefuse(fn () => $this->envoyer(500, 'pas le bon'), 'Mot de passe incorrect');

        $essais = (int) Reglages::valeur('argent.envoi_essais_mot_de_passe');
        for ($i = 1; $i < $essais; $i++) {
            $this->assertRefuse(fn () => $this->envoyer(500, 'pas le bon'));
        }
        // Même le bon mot de passe est refusé, le temps du blocage.
        $this->assertRefuse(fn () => $this->envoyer(500), 'Trop de mots de passe faux');
        $this->assertTrue(Historique::query()->where('action', 'argent.envoi_bloque')->exists());
    }

    public function test_un_double_clic_n_envoie_qu_une_fois(): void
    {
        $uuid = (string) Str::uuid();
        $premier = $this->envoyer(500, uuid: $uuid);
        $second = $this->envoyer(500, uuid: $uuid);

        $this->assertSame($premier->id, $second->id);
        $this->assertSame(1500, $this->solde($this->expediteur));
        $this->assertSame(1, Historique::query()->where('action', 'argent.envoi')->count());

        // Le même identifiant pour un autre montant : refusé.
        $this->expectException(OperationRefusee::class);
        $this->envoyer(600, uuid: $uuid);
    }

    public function test_un_expediteur_zk_desactive_ou_en_mode_absence_ne_peut_pas_envoyer(): void
    {
        $this->expediteur->update(['zk_asso' => true]);
        $this->assertRefuse(fn () => $this->envoyer(500), 'ZK');

        $this->expediteur->update(['zk_asso' => false, 'etat' => EtatCompte::Desactive]);
        $this->assertRefuse(fn () => $this->envoyer(500));

        $this->expediteur->update(['etat' => EtatCompte::Actif]);
        app(Journal::class)->changerModeAbsence(Entite::Asso, $this->expediteur->id, true);
        $this->assertRefuse(fn () => $this->envoyer(500), 'mode absence');
    }

    public function test_pas_d_envoi_vers_un_compte_ferme_ni_vers_soi_meme(): void
    {
        $this->destinataire->update(['etat' => EtatCompte::Desactive]);
        $this->assertRefuse(fn () => $this->envoyer(500), 'ne peut pas recevoir');

        $this->destinataire->update(['etat' => EtatCompte::Archive]);
        $this->assertRefuse(fn () => $this->envoyer(500), 'ne peut pas recevoir');

        $this->assertRefuse(fn () => $this->envoyer(500, destinataire: $this->expediteur), 'soi-même');
    }

    public function test_un_zk_mp_n_empeche_pas_d_envoyer_depuis_le_compte_asso(): void
    {
        $this->expediteur->update(['zk_mp' => true]);
        $this->envoyer(500);

        $this->assertSame(500, $this->solde($this->destinataire));
    }

    public function test_un_destinataire_zk_peut_recevoir(): void
    {
        $this->destinataire->update(['zk_asso' => true, 'motif_zk_asso' => 'Perte de carte']);
        $this->envoyer(500);

        $this->assertSame(500, $this->solde($this->destinataire));
    }

    public function test_le_module_eteint_refuse_tout_envoi(): void
    {
        Reglages::definir('modules.envois', 0, null);

        $this->assertRefuse(fn () => $this->envoyer(500), 'fermés');
    }

    public function test_le_tresorier_annule_un_envoi_en_contre_ecriture_une_seule_fois(): void
    {
        $envoi = $this->envoyer(800);
        $tresorier = Pg::factory()->create();
        $this->donnerRole($tresorier, [Permission::Tresorerie]);

        app(EnvoisEntrePg::class)->annuler($tresorier, $envoi, 'Erreur de destinataire, Gourde est d’accord');

        $this->assertSame(2000, $this->solde($this->expediteur));
        $this->assertSame(0, $this->solde($this->destinataire));
        $this->assertNotNull($envoi->fresh()->annule_le);
        $this->assertSame(2, Mouvement::de(Entite::Asso)->where('type', TypeMouvement::Annulation->value)->count());
        $this->assertSame([], app(Journal::class)->ecarts(Entite::Asso));

        $this->expectException(OperationRefusee::class);
        app(EnvoisEntrePg::class)->annuler($tresorier, $envoi->fresh(), 'Encore');
    }

    public function test_seul_le_tresorier_annule_et_avec_un_motif(): void
    {
        $envoi = $this->envoyer(800);
        $tresorier = Pg::factory()->create();
        $this->donnerRole($tresorier, [Permission::Tresorerie]);

        foreach ([[$this->expediteur, 'Je me suis trompé'], [$tresorier, '  ']] as [$auteur, $motif]) {
            try {
                app(EnvoisEntrePg::class)->annuler($auteur, $envoi, $motif);
                $this->fail('L’annulation aurait dû être refusée.');
            } catch (OperationRefusee) {
            }
        }
        $this->assertNull($envoi->fresh()->annule_le);
        $this->assertSame(800, $this->solde($this->destinataire));
    }

    public function test_l_annulation_ne_met_pas_le_destinataire_sous_le_decouvert(): void
    {
        $envoi = $this->envoyer(2000);
        // Le destinataire a tout dépensé, et plus que le découvert autorisé ne couvrirait.
        $decouvert = app(Journal::class)->decouvertAutorise(Entite::Asso);
        $this->crediter($this->destinataire, -(2000 + $decouvert - 100));
        $tresorier = Pg::factory()->create();
        $this->donnerRole($tresorier, [Permission::Tresorerie]);

        try {
            app(EnvoisEntrePg::class)->annuler($tresorier, $envoi, 'Erreur');
            $this->fail('L’annulation aurait dû être refusée.');
        } catch (OperationRefusee) {
        }

        // Rien n'a bougé, ni d'un côté ni de l'autre.
        $this->assertSame(0, $this->solde($this->expediteur));
        $this->assertNull($envoi->fresh()->annule_le);
        $this->assertSame(0, Mouvement::de(Entite::Asso)->where('type', TypeMouvement::Annulation->value)->count());
    }

    public function test_un_envoi_du_montant_d_une_recharge_toute_recente_est_a_verifier(): void
    {
        $this->crediter($this->expediteur, 3000, type: TypeMouvement::RechargeCb);

        $this->assertTrue($this->envoyer(3000)->a_verifier);
        $this->assertFalse($this->envoyer(1000)->a_verifier);

        // Une heure plus tard, plus d'alerte.
        $this->crediter($this->expediteur, 900, type: TypeMouvement::ApproEspeces);
        $this->travel(61)->minutes();
        $this->assertFalse($this->envoyer(900)->a_verifier);
    }

    public function test_les_libelles_nomment_l_autre_pg_et_le_motif(): void
    {
        $envoi = $this->envoyer(500, motif: 'Le kebab');
        $mouvements = Mouvement::de(Entite::Asso)->whereIn('id', [$envoi->debit_mouvement_id, $envoi->credit_mouvement_id])->get();

        $libelles = app(EnvoisEntrePg::class)->libelles($mouvements);

        $this->assertSame('Envoi à '.$this->destinataire->nomAffiche().' : Le kebab', $libelles['1-'.$envoi->debit_mouvement_id]);
        $this->assertSame('Reçu de '.$this->expediteur->nomAffiche().' : Le kebab', $libelles['1-'.$envoi->credit_mouvement_id]);
    }

    public function test_les_envois_sont_dans_mes_donnees_et_leur_motif_s_efface_a_l_anonymisation(): void
    {
        $envoi = $this->envoyer(2000, motif: 'Pour Gourde');

        $export = app(ExportDonnees::class)->pour($this->destinataire);
        $this->assertSame('reçu', $export['comptes']['Asso']['envois_entre_pg'][0]['sens']);
        $this->assertSame('Pour Gourde', $export['comptes']['Asso']['envois_entre_pg'][0]['motif']);

        // L'expéditeur a tout envoyé : son solde est à zéro, on peut l'anonymiser.
        app(DonneesPersonnelles::class)->anonymiser($this->expediteur->fresh(), $this->adminIresam()->id);

        $this->assertNull($envoi->fresh()->motif);
        $this->assertSame(2000, $this->solde($this->destinataire));
    }

    public function test_le_destinataire_est_prevenu_de_l_envoi(): void
    {
        $this->envoyer(750, motif: 'La pizza');

        $avis = $this->destinataire->fresh()->notifications()->first();
        $this->assertSame('Envoi reçu', $avis->data['titre']);
        $this->assertStringContainsString('7,50', $avis->data['texte']);
        $this->assertStringContainsString('La pizza', $avis->data['texte']);
        $this->assertSame(0, $this->expediteur->fresh()->notifications()->count());
    }

    public function test_un_envoi_signale_previent_le_tresorier_sans_rien_bouger(): void
    {
        $tresorier = Pg::factory()->create();
        $this->donnerRole($tresorier, [Permission::Tresorerie]);
        $envoi = $this->envoyer(500);
        Notification::fake();
        $envois = app(EnvoisEntrePg::class);

        try {
            $envois->signaler(Pg::factory()->create(), $envoi, 'Pas à moi');
            $this->fail('Un tiers ne signale pas.');
        } catch (OperationRefusee) {
        }
        $envois->signaler($this->expediteur, $envoi->fresh(), 'Trompé de personne');

        Notification::assertSentTo($tresorier, Avis::class, fn (Avis $a) => $a->titre === 'Envoi signalé');
        $this->assertTrue($envoi->fresh()->signalementEnAttente());
        $this->assertSame(1500, $this->solde($this->expediteur));

        $this->expectException(OperationRefusee::class);
        try {
            $envois->signaler($this->destinataire, $envoi->fresh(), 'Encore');
        } finally {
            $envois->classerLeSignalement($tresorier, $envoi->fresh());
            $this->assertFalse($envoi->fresh()->signalementEnAttente());
        }
    }

    public function test_le_signalement_se_fait_depuis_la_page_des_envois(): void
    {
        $envoi = $this->envoyer(500);

        Livewire::actingAs($this->destinataire)->test(EnvoyerAUnPg::class)
            ->call('ouvrirLeSignalement', '1-'.$envoi->id)
            ->set('motifSignalement', 'Je ne connais pas ce PG')
            ->call('envoyerLeSignalement')
            ->assertSet('erreur', null)
            ->assertSee('Signalé au trésorier.');

        $this->assertSame($this->destinataire->id, $envoi->fresh()->signale_par_pg_id);
    }

    public function test_le_meme_envoi_redemande_apres_avoir_tout_envoye_ne_dit_pas_solde_insuffisant(): void
    {
        // Mauvais réseau : l'envoi de tout le solde est parti, la réponse s'est
        // perdue, le PG rappuie. Avant : « Tu as 0,00 €… » alors que c'est fait.
        $uuid = (string) Str::uuid();
        $premier = $this->envoyer(2000, uuid: $uuid);
        $second = $this->envoyer(2000, uuid: $uuid);

        $this->assertSame($premier->id, $second->id);
        $this->assertSame(0, $this->solde($this->expediteur));
        $this->assertSame(2000, $this->solde($this->destinataire));
        $this->assertSame(1, EnvoiEntrePg::de(Entite::Asso)->count());

        // Toujours avec le mot de passe, et jamais pour un autre montant.
        foreach ([[2000, 'faux'], [1000, 'password']] as [$centimes, $motDePasse]) {
            try {
                $this->envoyer($centimes, $motDePasse, uuid: $uuid);
                $this->fail('Aurait dû être refusé.');
            } catch (OperationRefusee) {
                $this->assertSame(1, EnvoiEntrePg::de(Entite::Asso)->count());
            }
        }
    }
}
