<?php

namespace Database\Factories;

use App\Domaines\Annonces\Annonce;
use App\Domaines\Annonces\StatutAnnonce;
use App\Domaines\Annuaire\Pg;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Fausses annonces (dev et tests). Par défaut un brouillon normal ; les états
 * publiee(), importante(), planifiee(), terminee(), retiree() se combinent :
 * Annonce::factory()->publiee()->importante().
 *
 * @extends Factory<Annonce>
 */
class AnnonceFactory extends Factory
{
    protected $model = Annonce::class;

    public function definition(): array
    {
        return [
            'titre' => 'Annonce '.$this->faker->unique()->numberBetween(1, 99999),
            'texte' => 'Un texte **court** pour dire l’essentiel.',
            'importante' => false,
            'statut' => StatutAnnonce::Brouillon,
            'debut_le' => null,
            'fin_le' => null,
            'publiee_le' => null,
            'auteur_pg_id' => Pg::factory(),
        ];
    }

    public function publiee(): static
    {
        return $this->state(fn () => ['statut' => StatutAnnonce::Publiee, 'publiee_le' => now()->subHour()]);
    }

    public function importante(): static
    {
        return $this->state(fn () => ['importante' => true]);
    }

    public function planifiee(): static
    {
        return $this->publiee()->state(fn () => ['debut_le' => now()->addDays(2)]);
    }

    public function terminee(): static
    {
        return $this->publiee()->state(fn () => ['debut_le' => now()->subDays(5), 'fin_le' => now()->subDay()]);
    }

    public function retiree(): static
    {
        return $this->state(fn () => ['statut' => StatutAnnonce::Retiree, 'publiee_le' => now()->subDay()]);
    }
}
