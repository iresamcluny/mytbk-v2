<?php

namespace App\Domaines\Harpags;

use App\Domaines\Annuaire\Pg;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un PG d'une liste de buquage, avec sa quantité.
 *
 * @property int $id
 * @property int $liste_id
 * @property int $pg_id
 * @property int $quantite
 */
class LigneListeBuquage extends Model
{
    protected $table = 'lignes_liste_buquage';

    public $timestamps = false;

    protected $guarded = ['id'];

    public function pg(): BelongsTo
    {
        return $this->belongsTo(Pg::class, 'pg_id');
    }
}
