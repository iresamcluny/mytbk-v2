<?php

namespace App\Domaines\Sondages;

use Illuminate\Database\Eloquent\Model;

/**
 * « Ce PG a voté » : sert à l'obligation de voter. Jamais liée au bulletin
 * quand le vote est anonyme (ni date, ni numéro, voir la migration).
 *
 * @property int $sondage_id
 * @property int $pg_id
 * @property bool $hors_delai
 */
class ParticipationSondage extends Model
{
    protected $table = 'sondage_participations';

    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['hors_delai' => 'boolean'];
    }
}
