<?php

namespace App\Domaines\Sondages;

use App\Domaines\Annuaire\Pg;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un bulletin : un choix coché. Vote anonyme : pg_id vide, pas de date.
 * Vote public : pg_id renseigné.
 *
 * @property string $id
 * @property int $sondage_id
 * @property ?int $choix_id
 * @property ?string $texte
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

    /** Qui a voté : vide pour un vote anonyme. */
    public function pg(): BelongsTo
    {
        return $this->belongsTo(Pg::class, 'pg_id');
    }
}
