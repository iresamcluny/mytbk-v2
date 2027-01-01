<?php

namespace Tests\Feature\Deploiement;

use Tests\TestCase;

/**
 * mytbk-maj-auto joué pour de vrai : un dépôt git jetable sert de GitHub,
 * la sauvegarde, la mise à jour et curl sont remplacés par de faux scripts.
 */
class MiseAJourAutomatiqueTest extends TestCase
{
    private string $bac;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bac = sys_get_temp_dir().'/mytbk-maj-auto-'.bin2hex(random_bytes(6));
        mkdir($this->bac.'/bin', 0700, true);

        $git = 'git -c user.email=test@example.test -c user.name=Test -c commit.gpgsign=false';
        $this->sh("git init -q -b main origine && cd origine && echo un > f && git add f && $git commit -qm un");
        $this->sh('git clone -q origine site && mkdir -p site/storage/framework');

        $this->faux('mytbk-sauvegarde', 'echo sauvegarde >> "$BAC/appels"; [ ! -f "$BAC/sauvegarde-ratee" ]');
        // Comme le vrai : change le code, et laisse le site en maintenance s'il échoue.
        $this->faux('mytbk-maj-prod', <<<'SH'
            echo "maj ${1:-main}" >> "$BAC/appels"
            cd "$BAC/site"
            touch storage/framework/down
            git checkout -q -f "${1:-origin/main}"
            [ -n "${1:-}" ] || [ ! -f "$BAC/maj-ratee" ] || exit 1
            rm storage/framework/down
            SH);
        $this->faux('curl', 'printf \'{"check_runs":[{"name":"tests","status":"completed","conclusion":"%s"}]}\' "$(cat "$BAC/ci")"');
        file_put_contents($this->bac.'/ci', 'success');
    }

    protected function tearDown(): void
    {
        exec('rm -rf '.escapeshellarg($this->bac));

        parent::tearDown();
    }

    public function test_le_script_est_executable_et_lance_par_systemd_toutes_les_5_minutes(): void
    {
        $this->assertTrue(is_executable(base_path('deploiement/mytbk-maj-auto')));
        $this->assertStringContainsString('ExecStart=/usr/local/bin/mytbk-maj-auto', file_get_contents(base_path('deploiement/mytbk-maj-auto.service')));
        $this->assertStringContainsString('OnUnitActiveSec=5min', file_get_contents(base_path('deploiement/mytbk-maj-auto.timer')));
    }

    public function test_une_nouvelle_version_verte_est_sauvegardee_puis_deployee_une_seule_fois(): void
    {
        $this->lancer();
        $this->assertSame([], $this->appels(), 'rien de neuf : rien à faire');

        $this->nouveauCommit('f');
        $this->lancer();
        $this->lancer();

        $this->assertSame(['sauvegarde', 'maj main'], $this->appels());
    }

    public function test_rien_ne_bouge_si_la_ci_n_est_pas_verte(): void
    {
        $this->nouveauCommit('f');
        file_put_contents($this->bac.'/ci', 'failure');
        $this->lancer();
        $this->assertSame([], $this->appels());

        // CI relancée et verte : la même version part.
        file_put_contents($this->bac.'/ci', 'success');
        $this->lancer();
        $this->assertSame(['sauvegarde', 'maj main'], $this->appels());
    }

    public function test_arreter_et_les_horaires_retiennent_la_mise_a_jour(): void
    {
        $this->nouveauCommit('f');

        $this->lancer('arreter');
        $this->lancer();
        $this->lancer('reprendre');
        $this->lancer(heure: 22);
        $this->assertSame([], $this->appels());

        $this->lancer(heure: 6);
        $this->assertSame(['sauvegarde', 'maj main'], $this->appels());
    }

    public function test_les_horaires_se_changent_sans_toucher_au_script(): void
    {
        $this->nouveauCommit('f');
        file_put_contents($this->bac.'/reglages', "HEURES=\n");

        $this->lancer(heure: 22);

        $this->assertSame(['sauvegarde', 'maj main'], $this->appels());
    }

    public function test_sans_sauvegarde_rien_n_est_mis_a_jour(): void
    {
        $this->nouveauCommit('f');
        touch($this->bac.'/sauvegarde-ratee');

        $this->assertSame(1, $this->lancer());
        $this->lancer();

        $this->assertSame(['sauvegarde'], $this->appels());
    }

    public function test_un_echec_sans_migration_revient_a_la_version_d_avant(): void
    {
        $avant = $this->versionEnLigne();
        $this->nouveauCommit('f');
        touch($this->bac.'/maj-ratee');

        $this->assertSame(1, $this->lancer());
        $this->lancer();

        $this->assertSame(['sauvegarde', 'maj main', 'maj auto-avant'], $this->appels());
        $this->assertSame($avant, $this->versionEnLigne());
        $this->assertFileDoesNotExist($this->bac.'/site/storage/framework/down');
    }

    public function test_un_echec_avec_migration_laisse_le_site_en_maintenance(): void
    {
        $this->nouveauCommit('database/migrations/nouvelle.php');
        touch($this->bac.'/maj-ratee');

        $this->assertSame(1, $this->lancer());
        $this->lancer();

        $this->assertSame(['sauvegarde', 'maj main'], $this->appels());
        $this->assertFileExists($this->bac.'/site/storage/framework/down');
    }

    private function sh(string $commande): void
    {
        exec('cd '.escapeshellarg($this->bac)." && $commande 2>&1", $sortie, $code);
        $this->assertSame(0, $code, implode("\n", $sortie));
    }

    private function faux(string $nom, string $corps): void
    {
        file_put_contents("$this->bac/bin/$nom", "#!/bin/bash\n$corps\n");
        chmod("$this->bac/bin/$nom", 0700);
    }

    private function nouveauCommit(string $fichier): void
    {
        $this->sh('cd origine && mkdir -p '.dirname($fichier)." && echo deux >> $fichier && git add $fichier"
            .' && git -c user.email=test@example.test -c user.name=Test -c commit.gpgsign=false commit -qm deux');
    }

    private function lancer(string $mode = '', int $heure = 6): int
    {
        $env = [
            'BAC' => $this->bac,
            'PATH' => $this->bac.'/bin:'.getenv('PATH'),
            'MYTBK_DEPOT' => $this->bac.'/site',
            'MYTBK_SCRIPTS' => $this->bac.'/bin',
            'MYTBK_ETAT' => $this->bac.'/etat',
            'MYTBK_REGLAGES' => $this->bac.'/reglages',
            'MYTBK_JOURNAL' => $this->bac.'/journal',
            'MYTBK_HOME' => $this->bac,
            'MYTBK_COMME_SITE' => '',
            'MYTBK_HEURE' => (string) $heure,
        ];
        $prefixe = implode(' ', array_map(fn ($cle, $valeur) => $cle.'='.escapeshellarg($valeur), array_keys($env), $env));

        exec("$prefixe ".escapeshellarg(base_path('deploiement/mytbk-maj-auto'))." $mode 2>&1", $sortie, $code);

        return $code;
    }

    /** @return list<string> */
    private function appels(): array
    {
        return is_file($this->bac.'/appels') ? file($this->bac.'/appels', FILE_IGNORE_NEW_LINES) : [];
    }

    private function versionEnLigne(): string
    {
        return trim((string) shell_exec('git -C '.escapeshellarg($this->bac.'/site').' rev-parse HEAD'));
    }
}
