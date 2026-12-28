<?php

namespace App\Domaines\Pians;

use App\Domaines\Argent\Entite;
use App\Domaines\Caisse\Caisse;
use Database\Factories\PiansFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Un pian's : un bar ou un service (bb, foy's, zapointe, C-vis, micromarché…).
 * Il appartient à une seule entité (Asso ou MP), et ne débite que celle-ci.
 *
 * @property int $id
 * @property string $nom
 * @property string $slug
 * @property Entite $entite
 * @property bool $a_une_caisse
 * @property bool $libre_service
 * @property bool $boutique
 * @property bool $repro
 * @property bool $actif
 */
class Pians extends Model
{
    /** @use HasFactory<PiansFactory> */
    use HasFactory;

    protected static function newFactory(): PiansFactory
    {
        return PiansFactory::new();
    }

    protected $table = 'pians';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'entite' => Entite::class,
            'a_une_caisse' => 'boolean',
            'libre_service' => 'boolean',
            'boutique' => 'boolean',
            'repro' => 'boolean',
            'actif' => 'boolean',
        ];
    }

    /**
     * Les bars qui ont une caisse, pour le secours de la caisse : ceux d'une
     * entité pour un rôle de trésorier, tous sinon. Le menu et l'écran lisent
     * la même règle, pour ne pas montrer une entrée qui mène à un refus.
     */
    public function scopeAvecCaisse(Builder $requete, ?Entite $entite = null): Builder
    {
        return $requete->where('actif', true)->where('a_une_caisse', true)
            ->when($entite, fn (Builder $q) => $q->where('entite', $entite->value));
    }

    public function caisses(): HasMany
    {
        return $this->hasMany(Caisse::class, 'pians_id');
    }
}
