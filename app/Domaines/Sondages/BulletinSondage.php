<?php

namespace App\Domaines\Sondages;

use Illuminate\Database\Eloquent\Model;

/**
 * Un bulletin : un choix coché. Vote anonyme : pg_id vide, pas de date.
 * Vote public : pg_id renseigné.
 *
 * @property string $id
 * @property int $sondage_id
 * @property int $choix_id
 * @property ?int $pg_id
 * @property bool $hors_delai
 */
class BulletinSondage extends Model
{
    protected $table = 'sondage_bulletins';

    public $timestamps = false;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['hors_delai' => 'boolean'];
    }
}
