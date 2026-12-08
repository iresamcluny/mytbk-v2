<?php

namespace App\Domaines\Argent;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Pians\Pians;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Une ligne du journal comptable. JAMAIS modifiée ni supprimée :
 * pour corriger, on ajoute une contre-écriture (Journal::annuler).
 *
 * Ne pas créer de Mouvement directement : passer par App\Domaines\Argent\Journal.
 *
 * Chaque entité a sa propre base : utiliser Mouvement::de(Entite::Mp)
 * pour lire le journal MP.
 *
 * @property int $id
 * @property string $uuid
 * @property Entite $entite
 * @property int $pg_id
 * @property TypeMouvement $type
 * @property int $montant_centimes
 * @property ?int $operateur_pg_id
 * @property Canal $canal
 * @property ?int $pians_id
 * @property ?int $caisse_id
 * @property ?string $motif
 * @property ?int $annule_mouvement_id
 * @property ?string $lien_uuid
 * @property ?int $lot_id
 * @property Carbon $effectue_le
 * @property Carbon $enregistre_le
 */
class Mouvement extends Model
{
    protected $table = 'mouvements';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'entite' => Entite::class,
            'type' => TypeMouvement::class,
            'canal' => Canal::class,
            'montant_centimes' => 'integer',
            'effectue_le' => 'datetime',
            'enregistre_le' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Garde-fou : le journal ne se modifie jamais.
        static::updating(fn () => throw new LogicException('Un mouvement du journal ne se modifie jamais : faire une contre-écriture.'));
        static::deleting(fn () => throw new LogicException('Un mouvement du journal ne se supprime jamais : faire une contre-écriture.'));
    }

    /** Requête sur le journal d'une entité (chacune a sa base). */
    public static function de(Entite $entite): Builder
    {
        return static::on($entite->connexion());
    }

    public function pg(): BelongsTo
    {
        return $this->belongsTo(Pg::class, 'pg_id');
    }

    public function operateur(): BelongsTo
    {
        return $this->belongsTo(Pg::class, 'operateur_pg_id');
    }

    public function pians(): BelongsTo
    {
        return $this->belongsTo(Pians::class, 'pians_id');
    }

    /** Le détail d'un buquage, lu dans la base de la même entité. */
    public function lignes(): Builder
    {
        return BuquageLigne::de($this->entite)->where('mouvement_id', $this->id)->orderBy('id');
    }

    public function estUnDebit(): bool
    {
        return $this->montant_centimes < 0;
    }
}
