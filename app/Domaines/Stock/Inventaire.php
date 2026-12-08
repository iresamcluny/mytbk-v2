<?php

namespace App\Domaines\Stock;

use App\Domaines\Annuaire\Pg;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Un comptage du stock réel. Ses lignes sont les écarts avec le stock
 * théorique (mouvements de type inventaire).
 *
 * @property int $id
 * @property int $pians_id
 * @property int $auteur_pg_id
 */
class Inventaire extends Model
{
    protected $table = 'inventaires';

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    public function ecarts(): HasMany
    {
        return $this->hasMany(MouvementStock::class, 'inventaire_id');
    }

    public function auteur(): BelongsTo
    {
        return $this->belongsTo(Pg::class, 'auteur_pg_id');
    }
}
