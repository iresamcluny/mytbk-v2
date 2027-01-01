<?php

namespace Tests\Feature\Deploiement;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ScriptDeploiementTest extends TestCase
{
    public function test_le_script_de_deploiement_est_du_bash_valide_et_executable(): void
    {
        $chemin = base_path('deploiement/mytbk-maj-test');

        $this->assertFileExists($chemin);
        $this->assertTrue(is_executable($chemin));
        exec('bash -n '.escapeshellarg($chemin).' 2>&1', $sortie, $code);
        $this->assertSame(0, $code, implode("\n", $sortie));
    }

    public function test_le_script_ne_deploie_que_si_la_ci_est_verte_et_ne_touche_pas_aux_donnees(): void
    {
        $script = file_get_contents(base_path('deploiement/mytbk-maj-test'));

        $this->assertStringContainsString('check-runs', $script);
        // Seul le contrôle « tests » est attendu : « debordements » (long) ne retarde pas le déploiement.
        $this->assertStringContainsString('r["name"] == "tests"', $script);
        $this->assertStringContainsString('migrate --force', $script);
        // Jamais de remise à zéro ni de seed automatique : les données de test restent.
        $this->assertStringNotContainsString('artisan migrate:fresh', $script);
        $this->assertStringNotContainsString('db:seed', $script);
    }

    public function test_le_test_suit_dev_et_la_prod_suit_main_avec_une_ci_verte(): void
    {
        $this->assertStringContainsString('MYTBK_BRANCHE:-dev', file_get_contents(base_path('deploiement/mytbk-maj-test')));

        $prod = file_get_contents(base_path('deploiement/mytbk-maj-prod'));
        $this->assertStringContainsString('TAG=${1:-main}', $prod);
        $this->assertStringContainsString('r["name"] == "tests"', $prod);
        // Rien ne bouge (pas de maintenance) tant que la CI n'est pas verte.
        $this->assertLessThan(strpos($prod, 'artisan down'), strpos($prod, '[ "$etat" = vert ]'));
    }

    public function test_les_fichiers_systemd_sont_presents(): void
    {
        $this->assertStringContainsString('ExecStart=/usr/local/bin/mytbk-maj-test', file_get_contents(base_path('deploiement/mytbk-maj-test.service')));
        $this->assertStringContainsString('OnUnitActiveSec=2min', file_get_contents(base_path('deploiement/mytbk-maj-test.timer')));
    }

    /** @return list<array{string}> */
    public static function scriptsDeProd(): array
    {
        return [['mytbk-maj-prod'], ['mytbk-sauvegarde'], ['mytbk-copier-prod'], ['mytbk-recevoir-copie']];
    }

    #[DataProvider('scriptsDeProd')]
    public function test_les_scripts_de_prod_sont_du_bash_valide_et_executable(string $nom): void
    {
        $chemin = base_path("deploiement/$nom");

        $this->assertTrue(is_executable($chemin));
        exec('bash -n '.escapeshellarg($chemin).' 2>&1', $sortie, $code);
        $this->assertSame(0, $code, implode("\n", $sortie));
    }

    public function test_la_mise_a_jour_de_prod_exige_une_sauvegarde_et_ne_touche_pas_aux_donnees(): void
    {
        $script = file_get_contents(base_path('deploiement/mytbk-maj-prod'));

        $this->assertStringContainsString('derniere-sauvegarde', $script);
        $this->assertStringContainsString('composer install -q --no-dev', $script);
        $this->assertStringContainsString('migrate --force', $script);
        $this->assertStringContainsString('queue:restart', $script);
        $this->assertStringNotContainsString('artisan migrate:fresh', $script);
        $this->assertStringNotContainsString('db:seed', $script);
        // La maintenance commence avant de changer le code, et finit après les migrations et le cache.
        $this->assertLessThan(strpos($script, 'git checkout'), strpos($script, 'artisan down'));
        $this->assertLessThan(strpos($script, 'artisan up'), strpos($script, 'artisan optimize'));
    }

    public function test_la_sauvegarde_prend_les_deux_bases_les_fichiers_et_les_cles(): void
    {
        $script = file_get_contents(base_path('deploiement/mytbk-sauvegarde'));

        foreach (['DB_DATABASE', 'DB_MP_DATABASE', '--single-transaction', 'storage-app.tar.gz', '.env'] as $attendu) {
            $this->assertStringContainsString($attendu, $script);
        }
        $this->assertStringContainsString('mytbk-sauvegarde', file_get_contents(base_path('deploiement/mytbk-cron')));
        $this->assertStringContainsString('schedule:run', file_get_contents(base_path('deploiement/mytbk-cron')));
        $this->assertStringContainsString('queue:work', file_get_contents(base_path('deploiement/mytbk-file.service')));
    }

    public function test_le_guide_d_ouverture_reste_court_et_cite_les_controles(): void
    {
        $guide = file_get_contents(base_path('docs/guides/ouvrir-le-site-en-production.md'));

        $this->assertLessThan(150, substr_count($guide, "\n"));
        foreach (['mytbk:verifier-installation', 'mytbk:verifier-soldes', 'mytbk-sauvegarde', 'mytbk-maj-prod', 'MYTBK_PIN_CLE', 'APP_KEY', 'VAPID'] as $attendu) {
            $this->assertStringContainsString($attendu, $guide);
        }
    }

    public function test_la_copie_de_la_prod_sauvegarde_le_test_eteint_les_mails_puis_remplace(): void
    {
        $script = file_get_contents(base_path('deploiement/mytbk-recevoir-copie'));
        $chargement = substr($script, strpos($script, "\ncharger() {"), strpos($script, "\nrestaurer() {") - strpos($script, "\ncharger() {"));

        $etapes = ['garde_fous', 'arreter_tout', 'mytbk-sauvegarde', 'MAIL_MAILER=log', 'remplacer_base', 'mytbk:nettoyer-copie-de-prod', 'relancer_tout'];
        $places = array_map(fn (string $etape) => strpos($chargement, $etape), $etapes);
        $this->assertNotContains(false, $places);
        $triees = $places;
        sort($triees);
        $this->assertSame($triees, $places, 'L’ordre des étapes a changé.');
        // storage/app est un disque monté sur le test : le supprimer échoue (« Device or resource busy »).
        $this->assertStringNotContainsString('rm -rf "$DEPOT/storage/app"', $script);
        // Jamais sur un serveur qui se dit en prod.
        $this->assertStringContainsString('[ "$env" != production ]', $script);
    }

    public function test_la_prod_n_est_que_lue_par_la_copie(): void
    {
        $script = file_get_contents(base_path('deploiement/mytbk-copier-prod'));

        preg_match_all('/^\s*prod "(.*)/m', $script, $commandes);
        $this->assertNotEmpty($commandes[1]);
        foreach ($commandes[1] as $commande) {
            $this->assertDoesNotMatchRegularExpression('/\b(DROP|DELETE|UPDATE|INSERT|artisan|rm|mv|systemctl)\b/i', $commande);
        }
        $this->assertStringContainsString('VM=124', $script);
        $this->assertStringContainsString('--confirmer', $script);
    }
}
