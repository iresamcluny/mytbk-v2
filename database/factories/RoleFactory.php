<?php

namespace Database\Factories;

use App\Domaines\Droits\Role;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Pour les tests seulement : en vrai, un rôle se crée par GestionRoles::creerRole
 * (qui crée aussi le niveau chef² et le premier chef²).
 *
 * @extends Factory<Role>
 */
class RoleFactory extends Factory
{
    protected $model = Role::class;

    public function definition(): array
    {
        $nom = 'Rôle '.$this->faker->unique()->word();

        return [
            'nom' => $nom,
            'slug' => Str::slug($nom),
            'permissions_autorisees' => [],
            'gestion_deleguee' => true,
        ];
    }
}
