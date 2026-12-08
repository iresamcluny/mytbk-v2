<?php

namespace App\Domaines\Caisse;

use App\Domaines\Pians\Pians;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Un groupe de tuiles d'un bar (§ 5 bis), sur deux niveaux au plus :
 * « Bières », puis « Blondes », « Blanches »… On choisit un groupe en
 * caisse, et ses tuiles s'affichent.
 *
 * @property int $id
 * @property int $pians_id
 * @property ?int $parent_id
 * @property string $nom
 * @property int $ordre
 */
class GroupeProduits extends Model
{
    protected $table = 'groupes_produits';

    protected $guarded = ['id'];

    public function pians(): BelongsTo
    {
        return $this->belongsTo(Pians::class, 'pians_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function sousGroupes(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('ordre');
    }

    public function produits(): HasMany
    {
        return $this->hasMany(Produit::class, 'groupe_id');
    }
}
