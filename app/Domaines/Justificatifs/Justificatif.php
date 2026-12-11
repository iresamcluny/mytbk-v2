<?php

namespace App\Domaines\Justificatifs;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Entite;
use App\Domaines\Pians\Pians;
use App\Domaines\Stock\BonReception;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Une pièce comptable (ticket, facture, bon de commande) jointe à une dépense,
 * ou la déclaration « ticket perdu » avec son motif. Conservée 10 ans comme
 * les autres pièces comptables.
 *
 * @property int $id
 * @property ?int $pians_id
 * @property Entite $entite
 * @property ?int $bon_reception_id
 * @property int $auteur_pg_id
 * @property ?int $montant_ttc_centimes
 * @property ?string $fichier
 * @property ?string $nom_fichier
 * @property ?string $mime
 * @property bool $ticket_perdu
 * @property ?string $motif_perdu
 * @property StatutJustificatif $statut
 * @property ?string $motif_rejet
 * @property ?int $verifie_par_pg_id
 * @property ?Carbon $verifie_le
 */
class Justificatif extends Model
{
    protected $table = 'justificatifs';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'entite' => Entite::class,
            'statut' => StatutJustificatif::class,
            'ticket_perdu' => 'boolean',
            'montant_ttc_centimes' => 'integer',
            'verifie_le' => 'datetime',
        ];
    }

    public function bar(): BelongsTo
    {
        return $this->belongsTo(Pians::class, 'pians_id');
    }

    public function bon(): BelongsTo
    {
        return $this->belongsTo(BonReception::class, 'bon_reception_id');
    }

    public function auteur(): BelongsTo
    {
        return $this->belongsTo(Pg::class, 'auteur_pg_id');
    }

    public function verifiePar(): BelongsTo
    {
        return $this->belongsTo(Pg::class, 'verifie_par_pg_id');
    }

    public function aUnFichier(): bool
    {
        return $this->fichier !== null;
    }
}
