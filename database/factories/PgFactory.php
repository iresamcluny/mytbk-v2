<?php

namespace Database\Factories;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Entite;
use App\Domaines\Rgpd\Charte;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\DB;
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
            // Jamais 156 au hasard : sa police à part découpe le nom dans le HTML (Fams156).
            'fams' => (string) $this->faker->numberBetween(1, 155),
            'promo' => (string) $this->faker->randomElement([223, 224, 225]),
            'tbk' => 'Cl',
            // Sans apostrophe ni espace (« O'Connor », « Le Gall ») : une adresse invalide faisait échouer au hasard les tests de connexion.
            'email' => Str::lower(preg_replace('/[^A-Za-z0-9]+/', '', Str::ascii($prenom))).'.'.Str::lower(preg_replace('/[^A-Za-z0-9]+/', '', Str::ascii($nom))).'.'.$this->faker->unique()->numberBetween(1, 99999).'@example.test',
            'password' => static::$motDePasse ??= Hash::make('password'),
            'etat' => EtatCompte::Actif,
            'avec_alcool' => true,
        ];
    }

    /**
     * Par défaut, un faux PG a déjà accepté la charte : sinon chaque test
     * d'écran serait renvoyé sur la page de la charte. Pour tester la
     * première connexion : Pg::factory()->sansCharte().
     */
    public function configure(): static
    {
        return $this->afterCreating(fn (Pg $pg) => app(Charte::class)->accepter($pg));
    }

    public function sansCharte(): static
    {
        // Exécuté après l'acceptation automatique de configure().
        return $this->afterCreating(fn (Pg $pg) => DB::table('acceptations_charte')->where('pg_id', $pg->id)->delete());
    }

    public function etat(EtatCompte $etat): static
    {
        return $this->state(fn () => ['etat' => $etat]);
    }

    /** Un PG dont ce compte est ZK (bloqué) ; l'autre ne l'est pas. */
    public function zk(Entite $entite = Entite::Asso, string $motif = 'Test'): static
    {
        return $this->state(fn () => [$entite->colonneZk() => true, $entite->colonneMotifZk() => $motif]);
    }
}
