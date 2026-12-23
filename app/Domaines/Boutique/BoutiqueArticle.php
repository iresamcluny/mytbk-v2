<?php

namespace App\Domaines\Boutique;

use App\Domaines\Pians\Pians;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un article du catalogue de l'e-boutique : un nom, un prix, une image, un stock.
 *
 * @property int $id
 * @property int $pians_id
 * @property string $nom
 * @property int $prix_centimes
 * @property int $stock
 * @property ?string $image
 * @property bool $actif
 * @property int $ordre
 */
class BoutiqueArticle extends Model
{
    protected $table = 'boutique_articles';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['prix_centimes' => 'integer', 'stock' => 'integer', 'actif' => 'boolean', 'ordre' => 'integer'];
    }

    public function pians(): BelongsTo
    {
        return $this->belongsTo(Pians::class, 'pians_id');
    }

    /** Ce que voient les acheteurs : actif et en stock. À 0, l'article est invisible. */
    public function scopeEnVente(Builder $requete): Builder
    {
        return $requete->where('actif', true)->where('stock', '>', 0);
    }

    public function adresseImage(): ?string
    {
        return $this->image ? route('boutique.image', $this).'?v='.substr(md5($this->image), 0, 8) : null;
    }
}
