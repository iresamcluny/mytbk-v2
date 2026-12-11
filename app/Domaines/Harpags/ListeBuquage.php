<?php

namespace App\Domaines\Harpags;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Entite;
use App\Domaines\Pians\Pians;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Une liste de buquage soumise par un bar (§ 4.1) : une description, un
 * montant par unité, et pour chaque PG une quantité. Total d'un PG =
 * quantité × montant unitaire. Validée par les harpag's de l'entité du bar
 * (ListesDeBuquage).
 *
 * @property int $id
 * @property int $pians_id
 * @property Entite $entite
 * @property int $auteur_pg_id
 * @property string $description
 * @property int $montant_unitaire_centimes
 * @property StatutListe $statut
 * @property ?int $traite_par_pg_id
 * @property ?Carbon $traite_le
 * @property ?string $motif_refus
 * @property ?int $lot_id
 */
class ListeBuquage extends Model
{
    protected $table = 'listes_buquage';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'entite' => Entite::class,
            'statut' => StatutListe::class,
            'montant_unitaire_centimes' => 'integer',
            'traite_le' => 'datetime',
        ];
    }

    public function bar(): BelongsTo
    {
        return $this->belongsTo(Pians::class, 'pians_id');
    }

    public function auteur(): BelongsTo
    {
        return $this->belongsTo(Pg::class, 'auteur_pg_id');
    }

    public function lot(): BelongsTo
    {
        return $this->belongsTo(LotBuquage::class, 'lot_id');
    }

    public function lignes(): HasMany
    {
        return $this->hasMany(LigneListeBuquage::class, 'liste_id');
    }

    public function total(): int
    {
        return (int) $this->lignes->sum('quantite') * $this->montant_unitaire_centimes;
    }
}
