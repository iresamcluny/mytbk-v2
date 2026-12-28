<?php

namespace App\Domaines\Annonces;

use App\Domaines\Ciblage\TypeCible;
use Illuminate\Database\Eloquent\Model;

/**
 * Une promo, un groupe, un rôle ou un niveau visé par une annonce.
 *
 * @property int $id
 * @property int $annonce_id
 * @property TypeCible $type
 * @property string $valeur
 */
class CibleAnnonce extends Model
{
    protected $table = 'annonce_cibles';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['type' => TypeCible::class];
    }
}
