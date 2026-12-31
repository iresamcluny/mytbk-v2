<?php

namespace App\Domaines\Argent;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Une ligne de l'ancien Buqueur, reprise à la bascule pour l'historique.
 * Lecture seule : elle ne touche à aucun solde et ne s'annule pas.
 * Chaque entité a la sienne : AncienBuquage::de(Entite::Mp).
 *
 * @property int $id
 * @property int $pg_id
 * @property ?int $pians_id
 * @property int $ancien_id
 * @property int $montant_centimes
 * @property int $volume_ml
 * @property ?string $description
 * @property bool $annule
 * @property Carbon $effectue_le
 */
class AncienBuquage extends Model
{
    protected $table = 'anciens_buquages';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'pg_id' => 'integer',
            'pians_id' => 'integer',
            'ancien_id' => 'integer',
            'montant_centimes' => 'integer',
            'volume_ml' => 'integer',
            'annule' => 'boolean',
            'effectue_le' => 'datetime',
        ];
    }

    public static function de(Entite $entite): Builder
    {
        return static::on($entite->connexion());
    }
}
