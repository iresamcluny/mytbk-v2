<?php

namespace App\Domaines\Repro;

use App\Domaines\Caisse\Produit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Une ligne de la grille de prix du Repro d'un bar (§ 5 bis) : le prix d'une
 * feuille pour « format × couleur × recto/verso », ou d'une option.
 *
 * @property int $id
 * @property int $pians_id
 * @property string $cle
 * @property int $prix_centimes
 * @property ?int $produit_id
 */
class TarifRepro extends Model
{
    protected $table = 'tarifs_repro';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['prix_centimes' => 'integer'];
    }

    public function produit(): BelongsTo
    {
        return $this->belongsTo(Produit::class, 'produit_id');
    }
}
