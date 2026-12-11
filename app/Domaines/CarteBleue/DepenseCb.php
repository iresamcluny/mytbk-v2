<?php

namespace App\Domaines\CarteBleue;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Justificatifs\Justificatif;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Une dépense déclarée par un harpag's avec la carte bleue de l'asso : montant
 * payé, date, commerçant, motif, budget, et sa pièce (un Justificatif).
 *
 * @property int $id
 * @property int $declarant_pg_id
 * @property int $montant_centimes
 * @property Carbon $depense_le
 * @property string $commercant
 * @property string $motif
 * @property ?int $budget_id
 * @property ?Carbon $annulee_le
 */
class DepenseCb extends Model
{
    protected $table = 'depenses_cb';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['montant_centimes' => 'integer', 'depense_le' => 'date', 'annulee_le' => 'datetime'];
    }

    public function declarant(): BelongsTo
    {
        return $this->belongsTo(Pg::class, 'declarant_pg_id');
    }

    public function budget(): BelongsTo
    {
        return $this->belongsTo(BudgetCb::class, 'budget_id');
    }

    public function justificatif(): HasOne
    {
        return $this->hasOne(Justificatif::class, 'depense_cb_id');
    }

    public function ligne(): HasOne
    {
        return $this->hasOne(LigneReleve::class, 'depense_cb_id');
    }

    public function carte(): BelongsTo
    {
        return $this->belongsTo(CarteBancaire::class, 'carte_id');
    }
}
