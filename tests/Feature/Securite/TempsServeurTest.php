<?php

namespace Tests\Feature\Securite;

use Tests\TestCase;

/** L'en-tête « Server-Timing » : utile pour mesurer, absent en prod. */
class TempsServeurTest extends TestCase
{
    public function test_hors_prod_la_reponse_dit_ou_passe_le_temps(): void
    {
        $entete = $this->get('/login')->assertOk()->headers->get('Server-Timing');

        $this->assertMatchesRegularExpression(
            '/^demarrage;dur=[\d.]+, page;dur=[\d.]+, base;dur=[\d.]+;desc="\d+ requetes", premiere-requete;dur=[\d.]+, php;desc="[^"]*xdebug (oui|non)"$/',
            (string) $entete,
        );
    }

    public function test_en_prod_rien_n_est_dit(): void
    {
        $this->app['env'] = 'production';

        $this->assertNull($this->get('/login')->headers->get('Server-Timing'));
    }
}
