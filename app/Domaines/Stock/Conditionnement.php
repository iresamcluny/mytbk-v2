<?php

namespace App\Domaines\Stock;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Comment un article arrive : à l'unité, en pack de 6, en caisse de 24…
 * Chacun a son code-barres (EAN) et son nombre d'articles.
 *
 * @property int $id
 * @property int $pians_id
 * @property int $article_id
 * @property string $nom
 * @property int $unites
 * @property ?string $ean
 */
class Conditionnement extends Model
{
    protected $table = 'conditionnements';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['unites' => 'integer'];
    }

    public function article(): BelongsTo
    {
        return $this->belongsTo(ArticleStock::class, 'article_id');
    }
}
