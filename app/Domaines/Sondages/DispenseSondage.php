<?php

namespace App\Domaines\Sondages;

use App\Domaines\Annuaire\Pg;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un PG dispensé de voter (stage, mobilité…) : un sondage obligatoire ne le bloque pas.
 *
 * @property int $id
 * @property int $sondage_id
 * @property int $pg_id
 * @property int $accordee_par_pg_id
 * @property ?string $motif
 */
class DispenseSondage extends Model
{
    protected $table = 'sondage_dispenses';

    protected $guarded = ['id'];

    public function pg(): BelongsTo
    {
        return $this->belongsTo(Pg::class, 'pg_id');
    }
}
