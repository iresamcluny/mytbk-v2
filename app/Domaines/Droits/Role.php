<?php

namespace App\Domaines\Droits;

use App\Domaines\Argent\Entite;
use App\Domaines\Pians\Pians;
use Database\Factories\RoleFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Un rôle : « bb », « harpag's HA », « trésorier Asso », « iresam »…
 * Il a des niveaux (chef², zident, motiv'ss…) et des membres.
 * Modifier un rôle : passer par GestionRoles (garde-fous et historique).
 *
 * @property int $id
 * @property string $nom
 * @property string $slug
 * @property ?string $description
 * @property ?int $pians_id
 * @property ?Entite $entite
 * @property list<string> $permissions_autorisees
 * @property bool $gestion_deleguee
 * @property bool $dans_annuaire affiché dans l'annuaire (les membres gardent le rôle et ses droits)
 */
class Role extends Model
{
    /** @use HasFactory<RoleFactory> */
    use HasFactory;

    use VideLesDroitsEnMemoire;

    protected static function newFactory(): RoleFactory
    {
        return RoleFactory::new();
    }

    protected $table = 'roles';

    protected $guarded = ['id'];

    /** Comme en base : un rôle qu'on vient de créer est dans l'annuaire avant même d'être relu. */
    protected $attributes = ['dans_annuaire' => true];

    protected function casts(): array
    {
        return [
            'entite' => Entite::class,
            'permissions_autorisees' => 'array',
            'gestion_deleguee' => 'boolean',
            'dans_annuaire' => 'boolean',
        ];
    }

    public function scopeDansAnnuaire(Builder $query): void
    {
        $query->where('dans_annuaire', true);
    }

    public function pians(): BelongsTo
    {
        return $this->belongsTo(Pians::class, 'pians_id');
    }

    public function niveaux(): HasMany
    {
        return $this->hasMany(Niveau::class, 'role_id')->orderBy('rang');
    }

    public function membres(): HasMany
    {
        return $this->hasMany(MembreRole::class, 'role_id');
    }

    public function autorise(Permission $permission): bool
    {
        return in_array($permission->value, $this->permissions_autorisees, true);
    }

    public function nombreDeChefs(): int
    {
        return $this->membres()->whereHas('niveau', fn ($q) => $q->where('est_chef', true))->count();
    }
}
