<?php

namespace Tests\Feature\Rechargement;

use App\Domaines\Annuaire\BlocageNegatss;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Historique\Historique;
use App\Domaines\Rechargement\NegatifNotification;
use App\Domaines\Reglages\Reglages;
use App\Livewire\Rechargement\AlerteNegatif;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Le PG en négatif est prévenu (§ 3.3) : alerte sur l'accueil, et un mail de
 * rappel par soirée avant l'heure de blocage. Aucun argent ne bouge.
 */
class AlerteNegatifTest extends TestCase
{
    use RefreshDatabase;

    private function pgAvecSolde(int $asso, int $mp = 0, array $attributs = []): Pg
    {
        $pg = Pg::factory()->create($attributs);
        $journal = app(Journal::class);
        foreach ([[Entite::Asso, $asso], [Entite::Mp, $mp]] as [$entite, $centimes]) {
            $journal->ouvrirCompte($entite, $pg->id);
            if ($centimes > 0) {
                $journal->enregistrer(new NouvelleEcriture($entite, $pg->id, $entite === Entite::Asso ? TypeMouvement::RechargeCb : TypeMouvement::ApproEspeces, $centimes, $entite === Entite::Asso ? Canal::Prestataire : Canal::Caisse));
            } elseif ($centimes < 0) {
                $journal->enregistrer(new NouvelleEcriture($entite, $pg->id, TypeMouvement::Conso, $centimes, Canal::Caisse));
            }
        }

        return $pg;
    }

    private function ouvrirLeRechargementEnLigne(): void
    {
        Reglages::definir('rechargement.helloasso_actif', 1, null);
        Reglages::definir('helloasso.organisation', 'asso-test', null);
        Reglages::definir('helloasso.client_id', 'id-test', null);
        Reglages::definir('helloasso.client_secret', 'secret-test', null);
    }

    public function test_l_accueil_previent_le_pg_en_negatif_et_propose_de_recharger(): void
    {
        $this->ouvrirLeRechargementEnLigne();
        $pg = $this->pgAvecSolde(-500);

        Livewire::actingAs($pg)->test(AlerteNegatif::class)
            ->assertSee('data-test="alerte-negatif"', false)
            ->assertSee('Recharge avant 3 h')
            // D'un seul bloc : sinon le titre écarte le montant et le point (« −5,00 €  . »).
            ->assertSeeHtmlInOrder(['data-slot="heading"', '<span>', 'Ton compte Asso est à'])
            ->assertSee('data-test="alerte-recharger"', false);

        $this->actingAs($pg)->get(route('accueil'))->assertOk()->assertSee('data-test="alerte-negatif"', false);
    }

    public function test_rien_sur_l_accueil_si_le_pg_n_est_pas_en_negatif(): void
    {
        $pg = $this->pgAvecSolde(1000);

        Livewire::actingAs($pg)->test(AlerteNegatif::class)->assertDontSee('data-test="alerte-negatif"', false);
    }

    public function test_negatif_seulement_en_mp_pas_de_bouton_en_ligne(): void
    {
        $this->ouvrirLeRechargementEnLigne();
        $pg = $this->pgAvecSolde(1000, -300);

        Livewire::actingAs($pg)->test(AlerteNegatif::class)
            ->assertSee('data-test="alerte-negatif"', false)
            ->assertSee('Le compte MP se recharge en liquide')
            ->assertDontSee('data-test="alerte-recharger"', false);
    }

    public function test_deja_bloque_l_alerte_le_dit_sans_doubler_le_message_zk(): void
    {
        $pg = $this->pgAvecSolde(-500);
        app(BlocageNegatss::class)->appliquer();
        $this->assertTrue($pg->fresh()->estZk(Entite::Asso));

        $this->actingAs($pg->fresh())->get(route('accueil'))->assertOk()
            ->assertSee('Il se débloque tout seul')
            ->assertDontSee('vois le trésorier');
    }

    public function test_le_mail_part_une_fois_par_soiree_a_l_heure_du_rappel(): void
    {
        Notification::fake();
        $negatif = $this->pgAvecSolde(-500, 0, ['email' => 'negatif@example.test']);
        $positif = $this->pgAvecSolde(1000, 0, ['email' => 'positif@example.test']);
        $sansMail = $this->pgAvecSolde(-500, 0, ['email' => null]);

        // Pas l'heure : rien.
        Carbon::setTestNow(Carbon::today('Europe/Paris')->setTime(22, 0));
        $this->artisan('mytbk:prevenir-negatss')->assertSuccessful();
        Notification::assertNothingSent();

        // L'heure du rappel (minuit par défaut).
        Carbon::setTestNow(Carbon::tomorrow('Europe/Paris')->setTime(0, 5));
        $this->artisan('mytbk:prevenir-negatss')->assertSuccessful();
        Notification::assertSentTo($negatif, NegatifNotification::class);
        Notification::assertNotSentTo($positif, NegatifNotification::class);
        Notification::assertNotSentTo($sansMail, NegatifNotification::class);
        $this->assertSame(1, Historique::query()->where('action', 'negatif.prevenu')->count());

        // Relancé dans la même soirée : pas de second mail.
        $this->artisan('mytbk:prevenir-negatss', ['--maintenant' => true])->assertSuccessful();
        Notification::assertSentToTimes($negatif, NegatifNotification::class, 1);

        // Le lendemain soir, toujours négatif : nouveau rappel.
        Carbon::setTestNow(Carbon::now()->addDay());
        $this->artisan('mytbk:prevenir-negatss')->assertSuccessful();
        Notification::assertSentToTimes($negatif, NegatifNotification::class, 2);

        Carbon::setTestNow();
    }

    public function test_le_reglage_coupe_le_mail(): void
    {
        Notification::fake();
        Reglages::definir('argent.rappel_negatss_actif', 0, null);
        $this->pgAvecSolde(-500, 0, ['email' => 'negatif@example.test']);

        Carbon::setTestNow(Carbon::today('Europe/Paris')->setTime(0, 5));
        $this->artisan('mytbk:prevenir-negatss')->assertSuccessful();
        Notification::assertNothingSent();
        Carbon::setTestNow();
    }

    public function test_le_mail_dit_le_solde_et_l_heure_de_blocage(): void
    {
        $pg = $this->pgAvecSolde(-500, 0, ['email' => 'negatif@example.test']);
        $mail = (new NegatifNotification([['entite' => Entite::Asso, 'solde' => -500]], '3 h'))->toMail($pg);

        $texte = implode(' ', $mail->introLines);
        $this->assertStringContainsString('−5,00', $texte);
        $this->assertStringContainsString('avant 3 h', $texte);
    }
}
