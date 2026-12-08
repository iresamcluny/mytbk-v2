<?php

namespace App\Domaines\Annuaire;

use Database\Factories\GroupeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Groupe de PG : une promo (225), un événement (gala, invités) ou libre.
 *
 * @property int $id
 * @property string $nom
 * @property TypeGroupe $type
 * @property ?string $description
 */
class Groupe extends Model
{
    /** @use HasFactory<GroupeFactory> */
    use HasFactory;

    protected static function newFactory(): GroupeFactory
    {
        return GroupeFactory::new();
    }

    protected $table = 'groupes';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['type' => TypeGroupe::class];
    }

    public function membres(): BelongsToMany
    {
        return $this->belongsToMany(Pg::class, 'groupe_pg', 'groupe_id', 'pg_id');
    }
}
