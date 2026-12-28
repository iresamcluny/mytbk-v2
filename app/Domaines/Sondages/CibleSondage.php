<?php

namespace App\Domaines\Sondages;

use App\Domaines\Ciblage\TypeCible;
use Illuminate\Database\Eloquent\Model;

/**
 * Une promo, un groupe ou un rôle visé par un sondage.
 *
 * @property int $id
 * @property int $sondage_id
 * @property TypeCible $type
 * @property string $valeur
 */
class CibleSondage extends Model
{
    protected $table = 'sondage_cibles';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['type' => TypeCible::class];
    }
}
