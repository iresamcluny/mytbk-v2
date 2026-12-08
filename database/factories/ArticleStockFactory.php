<?php

namespace Database\Factories;

use App\Domaines\Pians\Pians;
use App\Domaines\Stock\ArticleStock;
use App\Domaines\Stock\Conditionnement;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ArticleStock> */
class ArticleStockFactory extends Factory
{
    protected $model = ArticleStock::class;

    public function definition(): array
    {
        return [
            'pians_id' => Pians::factory(),
            'nom' => ucfirst($this->faker->unique()->word()).' 33 cl',
            'unite' => 'bouteille',
            'seuil_alerte' => 0,
            'actif' => true,
        ];
    }

    /** Avec son conditionnement « à l'unité », comme un article créé à l'écran. */
    public function configure(): static
    {
        return $this->afterCreating(function (ArticleStock $a) {
            Conditionnement::create(['pians_id' => $a->pians_id, 'article_id' => $a->id, 'nom' => 'À l’unité', 'unites' => 1]);
        });
    }
}
