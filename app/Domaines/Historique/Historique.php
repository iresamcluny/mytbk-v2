<?php

namespace App\Domaines\Historique;

use App\Domaines\Annuaire\Pg;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Historique des actions : qui, quoi, quand (§ 2.1 bis, § 2.5…).
 * Une ligne n'est jamais modifiée ni supprimée.
 *
 * Utilisation :  Historique::noter('compte.bloque', $pg, ['motif' => $motif]);
 *
 * @property int $id
 * @property ?int $auteur_pg_id
 * @property string $action
 * @property ?string $sujet_type
 * @property ?int $sujet_id
 * @property ?array $details
 */
class Historique extends Model
{
    protected $table = 'historique';

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['details' => 'array'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('L’historique ne se modifie pas.'));
        static::deleting(fn () => throw new LogicException('L’historique ne se supprime pas.'));
    }

    /**
     * Ajoute une ligne. L'auteur est le PG connecté, sauf si on le précise
     * (null et personne de connecté = action du système).
     */
    public static function noter(string $action, ?Model $sujet = null, array $details = [], ?int $auteurPgId = null): self
    {
        return self::create([
            'auteur_pg_id' => $auteurPgId ?? auth()->id(),
            'action' => $action,
            'sujet_type' => $sujet ? class_basename($sujet) : null,
            'sujet_id' => $sujet?->getKey(),
            'details' => $details ?: null,
            'ip' => app()->runningInConsole() ? null : request()->ip(),
        ]);
    }

    public function auteur(): BelongsTo
    {
        return $this->belongsTo(Pg::class, 'auteur_pg_id');
    }

    /** Historique d'un objet (un PG, un rôle…), le plus récent d'abord. */
    public static function de(Model $sujet)
    {
        return self::query()
            ->where('sujet_type', class_basename($sujet))
            ->where('sujet_id', $sujet->getKey())
            ->latest('id');
    }
}
