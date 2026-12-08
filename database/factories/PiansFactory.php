<?php

namespace Database\Factories;

use App\Domaines\Argent\Entite;
use App\Domaines\Pians\Pians;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Pians> */
class PiansFactory extends Factory
{
    protected $model = Pians::class;

    public function definition(): array
    {
        $nom = 'bar '.$this->faker->unique()->word();

        return [
            'nom' => $nom,
            'slug' => Str::slug($nom),
            'entite' => Entite::Asso,
            'a_une_caisse' => true,
            'actif' => true,
        ];
    }

    public function mp(): static
    {
        return $this->state(fn () => ['entite' => Entite::Mp]);
    }
}
