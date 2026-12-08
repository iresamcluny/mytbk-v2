<?php

namespace App\Domaines\Argent;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Solde d'un PG dans une entité, gardé en cache.
 * C'est TOUJOURS la somme de ses mouvements (vérifié par mytbk:verifier-soldes).
 * Seul App\Domaines\Argent\Journal le modifie.
 *
 * @property int $pg_id
 * @property int $solde_centimes
 * @property ?Carbon $absence_depuis mode absence : débits bloqués par le PG
 */
class Solde extends Model
{
    protected $table = 'soldes';

    protected $primaryKey = 'pg_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'solde_centimes' => 'integer',
            'absence_depuis' => 'datetime',
            'ouvert_le' => 'datetime',
            'modifie_le' => 'datetime',
        ];
    }

    public static function de(Entite $entite): Builder
    {
        return static::on($entite->connexion());
    }
}
