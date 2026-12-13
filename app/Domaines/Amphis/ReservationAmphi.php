<?php

namespace App\Domaines\Amphis;

use App\Domaines\Annuaire\Pg;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Le créneau pris par un PG dans une plage, avec sa description et,
 * s'il en a un, le PDF de sa présentation.
 *
 * @property int $id
 * @property int $plage_id
 * @property int $pg_id
 * @property Carbon $debut
 * @property Carbon $fin
 * @property string $titre
 * @property ?string $description
 * @property StatutReservation $statut
 * @property ?string $motif
 * @property ?int $modifiee_par_pg_id
 * @property ?string $fichier_chemin
 * @property ?string $fichier_nom
 * @property ?int $fichier_taille
 * @property ?Carbon $fichier_depose_le
 * @property ?int $fichier_depose_par_pg_id
 */
class ReservationAmphi extends Model
{
    protected $table = 'reservations_amphi';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'statut' => StatutReservation::class,
            'debut' => 'datetime',
            'fin' => 'datetime',
            'fichier_taille' => 'integer',
            'fichier_depose_le' => 'datetime',
        ];
    }

    public function plage(): BelongsTo
    {
        return $this->belongsTo(PlageAmphi::class, 'plage_id');
    }

    public function pg(): BelongsTo
    {
        return $this->belongsTo(Pg::class, 'pg_id');
    }

    public function aUnPdf(): bool
    {
        return $this->fichier_chemin !== null;
    }

    public function minutes(): int
    {
        return (int) $this->debut->diffInMinutes($this->fin);
    }
}
