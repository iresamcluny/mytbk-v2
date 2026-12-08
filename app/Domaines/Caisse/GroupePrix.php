<?php

namespace App\Domaines\Caisse;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Un groupe de prix (§ 5 bis) : les paliers du zapointe. On change le prix
 * du groupe, et toutes ses consos suivent (GestionConsos::changerPrixDuGroupe).
 *
 * @property int $id
 * @property int $pians_id
 * @property string $nom
 * @property int $prix_centimes
 */
class GroupePrix extends Model
{
    protected $table = 'groupes_prix';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['prix_centimes' => 'integer'];
    }

    public function produits(): HasMany
    {
        return $this->hasMany(Produit::class, 'groupe_prix_id');
    }
}
