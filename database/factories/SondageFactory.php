<?php

namespace Database\Factories;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Sondages\Sondage;
use App\Domaines\Sondages\StatutSondage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Faux sondages (dev et tests). Par défaut : un brouillon pour tout le monde,
 * à vote public, avec deux choix. Les états publie(), clos(), anonyme()…
 * se combinent : Sondage::factory()->publie()->obligatoire()->clos().
 *
 * @extends Factory<Sondage>
 */
class SondageFactory extends Factory
{
    protected $model = Sondage::class;

    public function definition(): array
    {
        return [
            'titre' => 'Quel jour pour la soirée ? '.$this->faker->unique()->numberBetween(1, 99999),
            'description' => null,
            'createur_pg_id' => Pg::factory(),
            'choix_multiple' => false,
            'anonyme' => false,
            'resultats_en_direct' => false,
            'vote_modifiable' => false,
            'obligatoire' => false,
            'tous_les_pg' => true,
            'cloture_le' => now()->addDays(7),
            'statut' => StatutSondage::Brouillon,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Sondage $sondage) {
            if ($sondage->choix()->doesntExist()) {
                foreach (['Vendredi', 'Samedi'] as $position => $libelle) {
                    $sondage->choix()->create(['libelle' => $libelle, 'position' => $position]);
                }
            }
        });
    }

    public function propose(): static
    {
        return $this->state(['statut' => StatutSondage::Propose, 'propose_le' => now()]);
    }

    public function publie(): static
    {
        return $this->state(fn () => [
            'statut' => StatutSondage::Publie,
            'propose_le' => now()->subHour(),
            'publie_le' => now()->subMinutes(30),
        ]);
    }

    /** Publié et déjà clôturé (il y a deux jours). */
    public function clos(): static
    {
        return $this->publie()->state(fn () => [
            'cloture_le' => now()->subDays(2),
            'propose_le' => now()->subDays(9),
            'publie_le' => now()->subDays(8),
        ]);
    }

    public function anonyme(): static
    {
        return $this->state(['anonyme' => true, 'vote_modifiable' => false]);
    }

    public function obligatoire(): static
    {
        return $this->state(['obligatoire' => true]);
    }

    public function enDirect(): static
    {
        return $this->state(['resultats_en_direct' => true]);
    }
}
