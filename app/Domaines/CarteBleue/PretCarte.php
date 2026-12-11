<?php

namespace App\Domaines\CarteBleue;

use App\Domaines\Annuaire\Pg;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Un prêt de la carte bleue : qui l'a, depuis quand, rendue ou non.
 *
 * @property int $id
 * @property int $pg_id
 * @property int $prete_par_pg_id
 * @property ?string $note
 * @property Carbon $prete_le
 * @property ?Carbon $rendue_le
 */
class PretCarte extends Model
{
    protected $table = 'prets_carte';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['prete_le' => 'datetime', 'rendue_le' => 'datetime'];
    }

    public function detenteur(): BelongsTo
    {
        return $this->belongsTo(Pg::class, 'pg_id');
    }

    public function preteur(): BelongsTo
    {
        return $this->belongsTo(Pg::class, 'prete_par_pg_id');
    }

    public function carte(): BelongsTo
    {
        return $this->belongsTo(CarteBancaire::class, 'carte_id');
    }
}
