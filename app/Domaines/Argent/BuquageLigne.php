<?php

namespace App\Domaines\Argent;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Une ligne enregistrée d'un buquage (table `buquage_lignes`, dans la base
 * de l'entité). Écrite uniquement par Journal, jamais modifiée.
 *
 * @property int $id
 * @property int $mouvement_id
 * @property ?int $produit_id
 * @property string $libelle
 * @property int $quantite
 * @property int $prix_unitaire_centimes
 * @property int $degre_dixiemes
 * @property ?int $volume_cl
 */
class BuquageLigne extends Model
{
    protected $table = 'buquage_lignes';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'quantite' => 'integer',
            'prix_unitaire_centimes' => 'integer',
            'degre_dixiemes' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Une ligne de buquage ne se modifie jamais : annuler le buquage.'));
        static::deleting(fn () => throw new LogicException('Une ligne de buquage ne se supprime jamais : annuler le buquage.'));
    }

    public static function de(Entite $entite): Builder
    {
        return static::on($entite->connexion());
    }
}
