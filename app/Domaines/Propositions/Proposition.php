<?php

namespace App\Domaines\Propositions;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Droits\Role;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Une proposition d'amélioration d'un PG, adressée à un rôle ou à iresam (role_id vide).
 *
 * @property int $pg_id
 * @property ?int $role_id
 * @property string $texte
 * @property ?string $reponse
 * @property ?Carbon $traitee_le
 */
class Proposition extends Model
{
    public const IRESAM = 'iresam';

    protected $table = 'propositions';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['traitee_le' => 'datetime'];
    }

    public function auteur(): BelongsTo
    {
        return $this->belongsTo(Pg::class, 'pg_id');
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    public function destinataire(): string
    {
        return $this->role?->nom ?? self::IRESAM;
    }
}
