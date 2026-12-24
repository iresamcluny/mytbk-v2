<?php

namespace App\Domaines\Stock;

use App\Domaines\Annuaire\Pg;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Une ligne du journal de stock. Comme pour l'argent, elle n'est jamais
 * modifiée ni supprimée : une erreur se corrige par un mouvement inverse
 * (Stock::annuler).
 *
 * @property int $id
 * @property int $pians_id
 * @property int $article_id
 * @property TypeMouvementStock $type
 * @property int $quantite
 * @property ?int $valeur_achat_centimes
 * @property Saisie $saisie
 * @property ?int $bon_id
 * @property ?int $inventaire_id
 * @property ?string $entite
 * @property ?int $buquage_id
 * @property ?int $annule_mouvement_stock_id
 * @property ?string $motif
 * @property ?int $auteur_pg_id
 * @property Carbon $created_at
 */
class MouvementStock extends Model
{
    protected $table = 'mouvements_stock';

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'type' => TypeMouvementStock::class,
            'saisie' => Saisie::class,
            'quantite' => 'integer',
            'valeur_achat_centimes' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Un mouvement de stock ne se modifie jamais : faire un mouvement inverse.'));
        static::deleting(fn () => throw new LogicException('Un mouvement de stock ne se supprime jamais : faire un mouvement inverse.'));
    }

    public function article(): BelongsTo
    {
        return $this->belongsTo(ArticleStock::class, 'article_id');
    }

    public function auteur(): BelongsTo
    {
        return $this->belongsTo(Pg::class, 'auteur_pg_id');
    }

    /** Les mouvements encore valables : ceux qu'aucun mouvement inverse n'annule. */
    public function scopeNonAnnules(Builder $requete): Builder
    {
        return $requete->whereNotIn('id', self::whereNotNull('annule_mouvement_stock_id')->select('annule_mouvement_stock_id'));
    }

    public function estAnnule(): bool
    {
        return self::where('annule_mouvement_stock_id', $this->id)->exists();
    }
}
