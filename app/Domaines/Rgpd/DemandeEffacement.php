<?php

namespace App\Domaines\Rgpd;

use App\Domaines\Annuaire\Pg;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Demande d'effacement de ses données, faite par le PG depuis « Mes
 * données » et traitée à la main par un admin iresam (§ 2.7).
 *
 * @property int $id
 * @property int $pg_id
 * @property Carbon $demandee_le
 * @property ?Carbon $retiree_le
 * @property ?Carbon $traitee_le
 * @property ?string $decision anonymise ou refuse
 * @property ?string $reponse
 */
class DemandeEffacement extends Model
{
    protected $table = 'demandes_effacement';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'demandee_le' => 'datetime',
            'retiree_le' => 'datetime',
            'traitee_le' => 'datetime',
        ];
    }

    public function pg(): BelongsTo
    {
        return $this->belongsTo(Pg::class, 'pg_id');
    }

    /** Demandes ni retirées ni traitées : à traiter par un admin iresam. */
    public function scopeEnAttente(Builder $requete): Builder
    {
        return $requete->whereNull('retiree_le')->whereNull('traitee_le');
    }
}
