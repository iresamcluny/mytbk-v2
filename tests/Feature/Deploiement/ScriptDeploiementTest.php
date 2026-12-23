<?php

namespace Tests\Feature\Deploiement;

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

    public function test_les_fichiers_systemd_sont_presents(): void
    {
        $this->assertStringContainsString('ExecStart=/usr/local/bin/mytbk-maj-test', file_get_contents(base_path('deploiement/mytbk-maj-test.service')));
        $this->assertStringContainsString('OnUnitActiveSec=2min', file_get_contents(base_path('deploiement/mytbk-maj-test.timer')));
    }
}
