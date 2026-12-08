<?php

namespace Database\Factories;

use App\Domaines\Caisse\Produit;
use App\Domaines\Pians\Pians;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Produit> */
class ProduitFactory extends Factory
{
    protected $model = Produit::class;

    public function definition(): array
    {
        return [
            'pians_id' => Pians::factory(),
            'nom' => ucfirst($this->faker->unique()->word()),
            'prix_centimes' => $this->faker->randomElement([100, 150, 250, 300]),
            'degre_dixiemes' => 0,
            'actif' => true,
        ];
    }

    /** Une bière : 5,0 %, 25 cl. */
    public function alcoolisee(): static
    {
        return $this->state(fn () => ['degre_dixiemes' => 50, 'volume_cl' => 25]);
    }
}
