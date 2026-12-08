<?php

namespace Database\Factories;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Fausses données de PG (dev et tests). Jamais de vraies données dans le
 * dépôt (§ 18).
 *
 * @extends Factory<Pg>
 */
class PgFactory extends Factory
{
    protected $model = Pg::class;

    protected static ?string $motDePasse = null;

    private const BUQUES = [
        'Chacal', 'Pinpin', 'Zébulon', 'Gaufrette', 'Kro', 'Tonton', 'Biscotte', 'Raclette', 'Moustik',
        'Fennec', 'Pistache', 'Bourrin', 'Galopin', 'Popeye', 'Tartiflette', 'Ouistiti', 'Castor', 'Pépito',
    ];

    public function definition(): array
    {
        $prenom = $this->faker->firstName();
        $nom = $this->faker->lastName();

        return [
            'prenom' => $prenom,
            'nom' => $nom,
            'buque' => $this->faker->randomElement(self::BUQUES).' '.Str::upper($this->faker->lexify('?')),
            'fams' => (string) $this->faker->numberBetween(1, 160),
            'promo' => (string) $this->faker->randomElement([223, 224, 225]),
            'tbk' => 'Cl',
            'email' => Str::lower(Str::ascii($prenom.'.'.$nom)).'.'.$this->faker->unique()->numberBetween(1, 99999).'@example.test',
            'password' => static::$motDePasse ??= Hash::make('password'),
            'etat' => EtatCompte::Actif,
            'avec_alcool' => true,
        ];
    }

    public function etat(EtatCompte $etat): static
    {
        return $this->state(fn () => ['etat' => $etat]);
    }
}
