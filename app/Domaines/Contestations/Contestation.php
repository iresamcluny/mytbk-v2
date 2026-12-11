<?php

namespace App\Domaines\Contestations;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Entite;
use App\Domaines\Pians\Pians;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * La demande de vérifier un buquage (§ 3.12). Elle ne change aucun solde :
 * si le trésorier accepte, la correction est une contre-écriture du journal.
 *
 * @property int $id
 * @property Entite $entite
 * @property int $mouvement_id
 * @property int $pg_id
 * @property int $demandeur_pg_id
 * @property ?int $pians_id
 * @property ?int $operateur_pg_id
 * @property int $montant_centimes
 * @property ?string $description
 * @property string $motif
 * @property StatutContestation $statut
 * @property \Illuminate\Support\Carbon $echeance_le
 * @property ?string $reponse
 * @property ?int $traitee_par_pg_id
 * @property ?\Illuminate\Support\Carbon $traitee_le
 * @property ?int $contre_ecriture_id
 */
class Contestation extends Model
{
    protected $table = 'contestations';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'entite' => Entite::class,
            'statut' => StatutContestation::class,
            'montant_centimes' => 'integer',
            'echeance_le' => 'datetime',
            'traitee_le' => 'datetime',
        ];
    }

    public function compte(): BelongsTo
    {
        return $this->belongsTo(Pg::class, 'pg_id');
    }

    public function demandeur(): BelongsTo
    {
        return $this->belongsTo(Pg::class, 'demandeur_pg_id');
    }

    public function operateur(): BelongsTo
    {
        return $this->belongsTo(Pg::class, 'operateur_pg_id');
    }

    public function pians(): BelongsTo
    {
        return $this->belongsTo(Pians::class, 'pians_id');
    }

    public function traiteePar(): BelongsTo
    {
        return $this->belongsTo(Pg::class, 'traitee_par_pg_id');
    }

    public function enRetard(): bool
    {
        return $this->statut === StatutContestation::Ouverte && $this->echeance_le->isPast();
    }
}
