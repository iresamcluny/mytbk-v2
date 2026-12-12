<?php

namespace App\Domaines\Stock;

use App\Domaines\Pians\Pians;
use Database\Factories\ArticleStockFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Un article de stock (§ 5 bis) : ce qu'on compte sur l'étagère d'un bar
 * (une bouteille, un fût, un paquet de chips). Une conso vendue en consomme
 * un certain nombre (table produit_articles).
 *
 * Le stock est la somme des mouvements : voir Stock::quantite().
 *
 * @property int $id
 * @property int $pians_id
 * @property string $nom
 * @property string $unite
 * @property ?int $fut_volume_cl Si l'article est un fût : son volume en cl
 * @property int $seuil_alerte
 * @property bool $actif
 */
class ArticleStock extends Model
{
    /** @use HasFactory<ArticleStockFactory> */
    use HasFactory;

    protected static function newFactory(): ArticleStockFactory
    {
        return ArticleStockFactory::new();
    }

    protected $table = 'articles_stock';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['seuil_alerte' => 'integer', 'fut_volume_cl' => 'integer', 'actif' => 'boolean'];
    }

    public function pians(): BelongsTo
    {
        return $this->belongsTo(Pians::class, 'pians_id');
    }

    public function conditionnements(): HasMany
    {
        return $this->hasMany(Conditionnement::class, 'article_id')->orderBy('unites');
    }

    public function mouvements(): HasMany
    {
        return $this->hasMany(MouvementStock::class, 'article_id');
    }
}
