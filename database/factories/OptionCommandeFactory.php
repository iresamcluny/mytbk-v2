<?php

namespace Database\Factories;

use App\Domaines\Commandes\OptionCommande;
use App\Domaines\Pians\Pians;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<OptionCommande> */
class OptionCommandeFactory extends Factory
{
    protected $model = OptionCommande::class;

    public function definition(): array
    {
        return [
            'pians_id' => Pians::factory(),
            'nom' => 'Option '.$this->faker->unique()->word(),
            'groupe' => null,
            'supplement_centimes' => 0,
            'actif' => true,
            'en_rupture' => false,
        ];
    }
}
