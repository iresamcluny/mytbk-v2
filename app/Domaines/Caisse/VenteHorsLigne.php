<?php

namespace App\Domaines\Caisse;

use App\Domaines\Argent\Entite;
use App\Domaines\Pians\Pians;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Une vente faite sans le serveur : gardée par la caisse pendant une coupure,
 * ou notée sur la feuille papier. Voir HorsLigne.
 *
 * @property int $id
 * @property string $uuid
 * @property string $origine
 * @property Entite $entite
 * @property int $pians_id
 * @property ?int $caisse_id
 * @property ?int $pg_id
 * @property ?int $serveur_pg_id
 * @property Carbon $effectue_le
 * @property list<array{produit_id: int, libelle: string, quantite: int, prix_centimes: int}> $lignes
 * @property int $total_centimes
 * @property string $statut
 * @property ?string $motif_refus
 * @property ?int $mouvement_id
 * @property ?string $note
 * @property ?int $traitee_par_pg_id
 * @property ?Carbon $traitee_le
 * @property Carbon $recue_le
 */
class VenteHorsLigne extends Model
{
    public const ENREGISTREE = 'enregistree';

    public const REFUSEE = 'refusee';

    public const CLASSEE = 'classee';

    public const CAISSE = 'caisse';

    public const PAPIER = 'papier';

    public $timestamps = false;

    protected $table = 'ventes_hors_ligne';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'entite' => Entite::class,
            'lignes' => 'array',
            'total_centimes' => 'integer',
            'effectue_le' => 'datetime',
            'traitee_le' => 'datetime',
            'recue_le' => 'datetime',
        ];
    }

    public function pians(): BelongsTo
    {
        return $this->belongsTo(Pians::class, 'pians_id');
    }

    /** « 2 Kro, 1 Coca » */
    public function resume(): string
    {
        return collect($this->lignes)->map(fn (array $l) => $l['quantite'].' '.$l['libelle'])->join(', ');
    }
}
