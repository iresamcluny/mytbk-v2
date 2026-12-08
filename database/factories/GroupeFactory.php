<?php

namespace Database\Factories;

use App\Domaines\Annuaire\Groupe;
use App\Domaines\Annuaire\TypeGroupe;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Groupe> */
class GroupeFactory extends Factory
{
    protected $model = Groupe::class;

    public function definition(): array
    {
        return [
            'nom' => 'Groupe '.$this->faker->unique()->word(),
            'type' => TypeGroupe::Libre,
        ];
    }
}
