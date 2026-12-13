<?php

namespace App\Domaines\Amphis;

use App\Domaines\Droits\Role;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Un amphi réservable. Son rôle gestionnaire ouvre les plages et suit les
 * réservations ; sans rôle, seuls les admins iresam le gèrent.
 *
 * @property int $id
 * @property string $nom
 * @property ?string $lieu
 * @property ?int $role_id
 * @property bool $actif
 */
class Amphi extends Model
{
    protected $table = 'amphis';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['actif' => 'boolean'];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    public function plages(): HasMany
    {
        return $this->hasMany(PlageAmphi::class, 'amphi_id');
    }
}
