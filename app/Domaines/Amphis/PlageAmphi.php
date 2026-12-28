<?php

namespace App\Domaines\Amphis;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Une plage ouverte à la réservation : un amphi, un début, une fin.
 * En dehors des plages, rien n'est réservable.
 *
 * @property int $id
 * @property int $amphi_id
 * @property ?string $titre
 * @property Carbon $debut
 * @property Carbon $fin
 * @property int $creee_par_pg_id
 * @property ?Carbon $annulee_le
 * @property ?string $annulee_motif
 * @property bool $tous_les_pg
 * @property ?Carbon $prevenus_le
 */
class PlageAmphi extends Model
{
    protected $table = 'plages_amphi';

    protected $guarded = ['id'];

    protected $attributes = ['tous_les_pg' => true];

    protected function casts(): array
    {
        return [
            'debut' => 'datetime',
            'fin' => 'datetime',
            'annulee_le' => 'datetime',
            'tous_les_pg' => 'boolean',
            'prevenus_le' => 'datetime',
        ];
    }

    public function amphi(): BelongsTo
    {
        return $this->belongsTo(Amphi::class, 'amphi_id');
    }

    public function cibles(): HasMany
    {
        return $this->hasMany(CiblePlage::class, 'plage_id');
    }

    /** Les réservations, dans l'ordre de passage (annulées comprises). */
    public function reservations(): HasMany
    {
        return $this->hasMany(ReservationAmphi::class, 'plage_id')->orderBy('debut')->orderBy('id');
    }

    public function estAnnulee(): bool
    {
        return $this->annulee_le !== null;
    }

    public function estTerminee(): bool
    {
        return $this->fin->isPast();
    }

    /** Elle a commencé : plus d'annulation ni de dépôt par les PG. */
    public function aCommence(): bool
    {
        return $this->debut->isPast();
    }
}
