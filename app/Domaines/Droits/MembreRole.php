<?php

namespace App\Domaines\Droits;

use App\Domaines\Annuaire\Pg;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un PG dans un rôle, à un niveau.
 *
 * @property int $id
 * @property int $role_id
 * @property int $pg_id
 * @property int $niveau_id
 * @property Role $role
 * @property Niveau $niveau
 * @property Pg $pg
 */
class MembreRole extends Model
{
    use VideLesDroitsEnMemoire;

    protected $table = 'membres_role';

    protected $guarded = ['id'];

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    public function niveau(): BelongsTo
    {
        return $this->belongsTo(Niveau::class, 'niveau_id');
    }

    /** Ce rôle, à ce niveau, a-t-il des outils en mode service ? */
    public function donneUnModeService(): bool
    {
        // Le rôle d'un bar supprimé n'a plus d'outils (ils reviennent si on le restaure).
        if ($this->role->pians_id !== null && $this->role->pians?->actif === false) {
            return false;
        }

        return collect(Permission::depuisCodes($this->niveau->permissions))->contains(fn (Permission $p) => $p->ouvreLeModeService());
    }

    public function pg(): BelongsTo
    {
        return $this->belongsTo(Pg::class, 'pg_id');
    }
}
