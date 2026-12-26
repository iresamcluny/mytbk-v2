<?php

namespace App\Domaines\Biaude;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Une apparence enregistrée de « Ma Biaude », propre à un PG.
 *
 * @property int $id
 * @property int $pg_id
 * @property string $genre apparence, lien ou zagrisoscope (Apparences::GENRE_…)
 * @property ?string $jeton dans l'adresse d'une copie montrée
 * @property string $nom
 * @property array $reglages
 */
class ApparenceBiaude extends Model
{
    protected $table = 'biaude_apparences';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['reglages' => 'array'];
    }

    public function images(): HasMany
    {
        return $this->hasMany(ImageBiaude::class, 'apparence_id');
    }
}
