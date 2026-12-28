<?php

namespace App\Domaines\CarteBleue;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Un débit du relevé bancaire. Rapprochée de la dépense déclarée qui lui
 * correspond (même montant, date proche), ou laissée « sans justification ».
 *
 * @property int $id
 * @property int $releve_id
 * @property Carbon $date
 * @property string $libelle
 * @property int $montant_centimes
 * @property string $cle
 * @property ?int $depense_cb_id
 * @property ?int $depense_refusee_id détachée à la main : le rapprochement automatique ne la reprend pas
 * @property bool $rapprochee_auto
 */
class LigneReleve extends Model
{
    protected $table = 'lignes_releve';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['date' => 'date', 'montant_centimes' => 'integer', 'rapprochee_auto' => 'boolean'];
    }

    public function depense(): BelongsTo
    {
        return $this->belongsTo(DepenseCb::class, 'depense_cb_id');
    }

    public function releve(): BelongsTo
    {
        return $this->belongsTo(ReleveBancaire::class, 'releve_id');
    }

    public function carte(): BelongsTo
    {
        return $this->belongsTo(CarteBancaire::class, 'carte_id');
    }
}
