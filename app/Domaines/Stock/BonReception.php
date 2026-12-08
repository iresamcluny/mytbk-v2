<?php

namespace App\Domaines\Stock;

use App\Domaines\Annuaire\Pg;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Une livraison reçue (§ 5 bis) : fournisseur, date, auteur, et ses lignes
 * (des mouvements de stock de type réception, avec leur prix d'achat).
 *
 * @property int $id
 * @property int $pians_id
 * @property ?string $fournisseur
 * @property Carbon $recu_le
 * @property int $auteur_pg_id
 */
class BonReception extends Model
{
    protected $table = 'bons_reception';

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['recu_le' => 'date'];
    }

    public function lignes(): HasMany
    {
        return $this->hasMany(MouvementStock::class, 'bon_id');
    }

    public function auteur(): BelongsTo
    {
        return $this->belongsTo(Pg::class, 'auteur_pg_id');
    }
}
