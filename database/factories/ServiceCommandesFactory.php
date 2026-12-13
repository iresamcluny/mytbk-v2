<?php

namespace Database\Factories;

use App\Domaines\Commandes\ServiceCommandes;
use App\Domaines\Pians\Pians;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ServiceCommandes> */
class ServiceCommandesFactory extends Factory
{
    protected $model = ServiceCommandes::class;

    public function definition(): array
    {
        return [
            'pians_id' => Pians::factory()->state(['a_une_caisse' => false]),
            'prefixe' => 'B',
            'ouvert' => true,
        ];
    }
}
