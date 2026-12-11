<?php

namespace App\Domaines\CarteBleue;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Une enveloppe de dépenses à la carte bleue (un service, un projet, une
 * soirée) : on y rattache les dépenses pour voir ce qui est consommé.
 *
 * @property int $id
 * @property string $intitule
 * @property int $montant_centimes
 * @property ?Carbon $debut
 * @property ?Carbon $fin
 * @property bool $actif
 */
class BudgetCb extends Model
{
    protected $table = 'budgets_cb';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['montant_centimes' => 'integer', 'debut' => 'date', 'fin' => 'date', 'actif' => 'boolean'];
    }

    public function depenses(): HasMany
    {
        return $this->hasMany(DepenseCb::class, 'budget_id');
    }
}
