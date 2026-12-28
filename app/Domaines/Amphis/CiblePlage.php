<?php

namespace App\Domaines\Amphis;

use App\Domaines\Ciblage\TypeCible;
use Illuminate\Database\Eloquent\Model;

/**
 * Une promo, un groupe, un rôle ou un niveau qui peut réserver dans une plage.
 *
 * @property int $id
 * @property int $plage_id
 * @property TypeCible $type
 * @property string $valeur
 */
class CiblePlage extends Model
{
    protected $table = 'plage_amphi_cibles';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['type' => TypeCible::class];
    }
}
