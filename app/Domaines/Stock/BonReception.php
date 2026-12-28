<?php

namespace App\Domaines\Stock;

use App\Domaines\Annuaire\Pg;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Une livraison reçue (§ 5 bis) : fournisseur, date, auteur, et ses lignes
 * (des mouvements de stock de type réception, avec leur prix d'achat).
 *
 * @property int $id
 * @property int $pians_id
 * @property ?string $fournisseur
 * @property Carbon $recu_le
 * @property int $auteur_pg_id
 */
class BonReception extends Model
{
    protected $table = 'bons_reception';

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['recu_le' => 'date'];
    }

    public function lignes(): HasMany
    {
        return $this->hasMany(MouvementStock::class, 'bon_id');
    }

    /** Avec le nombre de lignes, et de celles que rien n'annule (pour estAnnule). */
    public function scopeAvecSesLignes(Builder $requete): Builder
    {
        return $requete->withCount(['lignes', 'lignes as lignes_valables_count' => fn ($q) => $q->nonAnnules()]);
    }

    /** Toutes ses lignes ont été annulées. À lire sur un bon chargé par avecSesLignes(). */
    public function estAnnule(): bool
    {
        return $this->lignes_count > 0 && $this->lignes_valables_count === 0;
    }

    public function auteur(): BelongsTo
    {
        return $this->belongsTo(Pg::class, 'auteur_pg_id');
    }
}
