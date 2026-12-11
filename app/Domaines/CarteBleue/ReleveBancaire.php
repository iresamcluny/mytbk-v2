<?php

namespace App\Domaines\CarteBleue;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Un relevé bancaire importé (fichier CSV de la banque). Ses lignes sont
 * rapprochées des dépenses déclarées.
 *
 * @property int $id
 * @property string $nom_fichier
 * @property string $empreinte
 * @property int $importe_par_pg_id
 * @property int $nombre_lignes
 * @property int $nombre_ignorees
 */
class ReleveBancaire extends Model
{
    protected $table = 'releves_bancaires';

    protected $guarded = ['id'];

    public function lignes(): HasMany
    {
        return $this->hasMany(LigneReleve::class, 'releve_id');
    }

    public function carte(): BelongsTo
    {
        return $this->belongsTo(CarteBancaire::class, 'carte_id');
    }
}
