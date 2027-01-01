<?php

namespace Tests\Feature\Installation;

use Illuminate\Console\Events\CommandStarting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Tests\TestCase;

/**
 * En prod, les commandes qui vident une base ou chargent de fausses données
 * sont refusées avant d'avoir rien fait, même avec --force.
 */
class RienDeDestructeurEnProdTest extends TestCase
{
    use RefreshDatabase;

    /** @return list<array{string}> */
    public static function commandesInterdites(): array
    {
        return [['migrate:fresh'], ['migrate:refresh'], ['migrate:reset'], ['db:wipe'], ['db:seed'], ['mytbk:preparer-test'], ['mytbk:nettoyer-copie-de-prod']];
    }

    #[DataProvider('commandesInterdites')]
    public function test_la_commande_est_refusee_en_prod_et_la_base_mp_reste_entiere(string $commande): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        try {
            event(new CommandStarting($commande, new ArrayInput([]), new NullOutput));
            $refusee = false;
        } catch (RuntimeException $erreur) {
            $refusee = str_contains($erreur->getMessage(), 'refusée en prod');
        }

        $this->assertTrue($refusee, "« $commande » aurait dû être refusée en prod.");

        // Avant ce garde-fou, migrate:fresh vidait la base MP avant même de demander « Êtes-vous sûr ? ».
        $this->assertTrue(Schema::connection('mp')->hasTable('soldes'));
    }

    public function test_les_migrations_ordinaires_restent_permises_en_prod(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        event(new CommandStarting('migrate', new ArrayInput([]), new NullOutput));
        event(new CommandStarting('migrate:rollback', new ArrayInput([]), new NullOutput));
        event(new CommandStarting('mytbk:migrer-buqueur', new ArrayInput([]), new NullOutput));

        $this->assertTrue(Schema::connection('mp')->hasTable('soldes'));
    }

    public function test_hors_prod_rien_n_est_refuse(): void
    {
        event(new CommandStarting('db:seed', new ArrayInput([]), new NullOutput));

        $this->assertTrue(true);
    }
}
