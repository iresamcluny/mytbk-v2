<?php

namespace Tests\Feature\Installation;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\Solde;
use App\Domaines\Installation\VerificationInstallation;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** La commande mytbk:verifier-installation : ce qu'elle voit, et qu'elle n'écrit rien. */
class VerifierInstallationTest extends TestCase
{
    use RefreshDatabase;

    /** Un serveur de prod bien réglé. */
    private function serveurBienRegle(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        config([
            'app.debug' => false,
            'app.url' => 'https://mytbk.example.test',
            'mytbk.pin_cle' => str_repeat('a', 64),
            'mytbk.proxies_de_confiance' => ['10.0.0.1'],
            'session.secure' => true,
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => 'smtp.exemple.net',
            'mail.from.address' => 'no-reply@exemple.net',
            'queue.default' => 'database',
            'logging.channels.stack.channels' => ['daily'],
            'logging.channels.daily.level' => 'info',
        ]);
        Cache::forever(VerificationInstallation::BATTEMENT_CRON, now()->timestamp);
    }

    /** @return array<string, string> niveau de chaque contrôle, par son nom */
    private function niveaux(bool $siteDeTest = false): array
    {
        $lignes = app(VerificationInstallation::class)->controler($siteDeTest);

        return array_column($lignes, 0, 1);
    }

    public function test_un_serveur_bien_regle_passe_sans_erreur(): void
    {
        $this->serveurBienRegle();

        $lignes = app(VerificationInstallation::class)->controler();
        $erreurs = array_values(array_filter($lignes, fn (array $l) => $l[0] === VerificationInstallation::ERREUR));

        $this->assertSame([], $erreurs);
        $this->artisan('mytbk:verifier-installation')->expectsOutputToContain('Installation prête')->assertSuccessful();
    }

    public function test_le_poste_de_dev_n_est_pas_pret_pour_la_prod(): void
    {
        config(['app.debug' => true, 'app.url' => 'http://localhost', 'mytbk.pin_cle' => null]);

        $niveaux = $this->niveaux();

        foreach (['APP_ENV', 'APP_DEBUG', 'APP_URL', 'MYTBK_PIN_CLE', 'Mail', 'Cron (tâches planifiées)'] as $controle) {
            $this->assertSame(VerificationInstallation::ERREUR, $niveaux[$controle], $controle);
        }
        $this->artisan('mytbk:verifier-installation')->expectsOutputToContain('erreur(s) à corriger')->assertFailed();
    }

    public function test_un_compte_de_demo_encore_utilisable_est_une_erreur_en_prod_pas_sur_le_test(): void
    {
        $this->serveurBienRegle();
        $demo = Pg::factory()->create(['email' => 'admin@example.test']);

        $this->assertSame(VerificationInstallation::ERREUR, $this->niveaux()['Comptes de démo']);

        $demo->forceFill(['etat' => EtatCompte::Archive])->save();
        $this->assertSame(VerificationInstallation::OK, $this->niveaux()['Comptes de démo']);

        $demo->forceFill(['etat' => EtatCompte::Actif])->save();
        $this->app->detectEnvironment(fn () => 'local');
        $niveaux = $this->niveaux(siteDeTest: true);
        $this->assertSame(VerificationInstallation::OK, $niveaux['Comptes de démo']);
        $this->assertSame(VerificationInstallation::OK, $niveaux['APP_ENV']);
    }

    public function test_un_cron_arrete_se_voit(): void
    {
        $this->serveurBienRegle();
        Cache::forever(VerificationInstallation::BATTEMENT_CRON, now()->subMinutes(20)->timestamp);

        $lignes = array_column(app(VerificationInstallation::class)->controler(), null, 1);

        $this->assertSame(VerificationInstallation::ERREUR, $lignes['Cron (tâches planifiées)'][0]);
        $this->assertStringContainsString('20 min', $lignes['Cron (tâches planifiées)'][2]);
    }

    public function test_le_cron_laisse_son_heure_de_passage(): void
    {
        $battement = collect(app(Schedule::class)->events())->first(fn (Event $e) => $e->description === 'mytbk-battement-du-cron');

        $this->assertNotNull($battement);
        $this->assertSame('* * * * *', $battement->expression);

        Cache::forget(VerificationInstallation::BATTEMENT_CRON);
        $battement->run($this->app);

        $this->assertEqualsWithDelta(now()->timestamp, Cache::get(VerificationInstallation::BATTEMENT_CRON), 5);
    }

    public function test_une_file_dont_le_worker_est_arrete_se_voit(): void
    {
        $this->serveurBienRegle();
        $tache = ['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'reserved_at' => null];

        // Une tâche qui vient d'arriver, ou prévue pour plus tard : normal.
        DB::table('jobs')->insert($tache + ['available_at' => now()->timestamp, 'created_at' => now()->timestamp]);
        DB::table('jobs')->insert($tache + ['available_at' => now()->addHour()->timestamp, 'created_at' => now()->timestamp]);
        $this->assertSame(VerificationInstallation::OK, $this->niveaux()['File d’attente']);

        DB::table('jobs')->insert($tache + ['available_at' => now()->subMinutes(30)->timestamp, 'created_at' => now()->subMinutes(30)->timestamp]);
        $this->assertSame(VerificationInstallation::ERREUR, $this->niveaux()['File d’attente']);
    }

    public function test_un_solde_qui_ne_colle_pas_a_ses_mouvements_est_une_erreur(): void
    {
        $this->serveurBienRegle();
        $pg = Pg::factory()->create();
        app(Journal::class)->ouvrirCompte(Entite::Mp, $pg->id);
        Solde::de(Entite::Mp)->where('pg_id', $pg->id)->update(['solde_centimes' => 500]);

        $niveaux = $this->niveaux();

        $this->assertSame(VerificationInstallation::ERREUR, $niveaux['Soldes = mouvements (MP)']);
        $this->assertSame(VerificationInstallation::OK, $niveaux['Soldes = mouvements (Asso)']);
    }

    public function test_des_limites_php_trop_basses_sont_signalees(): void
    {
        $this->assertSame(8.0, VerificationInstallation::enMo('8M'));
        $this->assertSame(1024.0, VerificationInstallation::enMo('1G'));
        $this->assertSame(2.0, VerificationInstallation::enMo('2048K'));
        $this->assertSame(1.0, VerificationInstallation::enMo('1048576'));

        $this->serveurBienRegle();
        $lignes = array_column(app(VerificationInstallation::class)->controler(), null, 1);
        $this->assertStringContainsString('client_max_body_size', $lignes['Taille d’envoi PHP'][2]);
    }

    public function test_la_commande_n_ecrit_rien(): void
    {
        $this->serveurBienRegle();
        Pg::factory()->create(['email' => 'demo@example.test']);

        $ecritures = [];
        foreach ([null, 'mp'] as $connexion) {
            DB::connection($connexion)->listen(function ($requete) use (&$ecritures) {
                if (preg_match('/^\s*(insert|update|delete|replace|alter|create|drop|truncate)\b/i', $requete->sql)) {
                    $ecritures[] = $requete->sql;
                }
            });
        }

        $this->artisan('mytbk:verifier-installation');

        $this->assertSame([], $ecritures);
    }

    /**
     * La mise à jour met le site en maintenance quelques minutes, puis lance ce contrôle : le cron
     * tourne toujours, il ne doit pas être dit « arrêté » parce que son battement a sauté la maintenance.
     */
    public function test_le_battement_du_cron_continue_pendant_la_maintenance(): void
    {
        $battement = collect(app(Schedule::class)->events())->first(fn (Event $e) => $e->description === 'mytbk-battement-du-cron');

        $this->assertTrue($battement->evenInMaintenanceMode);
    }
}
