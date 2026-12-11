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
 * @property ?Carbon $retour_valide_le
 * @property ?int $retour_valide_par_pg_id
 */
class PretCarte extends Model
{
    protected $table = 'prets_carte';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['prete_le' => 'datetime', 'rendue_le' => 'datetime', 'retour_valide_le' => 'datetime'];
    }

    public function detenteur(): BelongsTo
    {
        return $this->belongsTo(Pg::class, 'pg_id');
    }

    public function preteur(): BelongsTo
    {
        return $this->belongsTo(Pg::class, 'prete_par_pg_id');
    }

    /** Rendue, mais le trésorier n'a pas encore validé la saisie. */
    public function retourEnAttente(): bool
    {
        return $this->rendue_le !== null && $this->retour_valide_le === null;
    }

    public function carte(): BelongsTo
    {
        return $this->belongsTo(CarteBancaire::class, 'carte_id');
    }
}
