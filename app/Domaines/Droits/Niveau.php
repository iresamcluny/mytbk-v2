<?php

namespace App\Domaines\Droits;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Un niveau d'un rôle (chef², zident, motiv'ss…), rang 1 = le plus haut.
 *
 * @property int $id
 * @property int $role_id
 * @property string $nom
 * @property int $rang
 * @property bool $est_chef
 * @property list<string> $permissions
 */
class Niveau extends Model
{
    use VideLesDroitsEnMemoire;

    protected $table = 'niveaux';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'est_chef' => 'boolean',
            'permissions' => 'array',
        ];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    public function membres(): HasMany
    {
        return $this->hasMany(MembreRole::class, 'niveau_id');
    }

    public function donne(Permission $permission): bool
    {
        return in_array($permission->value, $this->permissions, true);
    }
}
