<?php

namespace App\Domaines\Boutique;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Pians\Pians;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Une commande de l'e-boutique, payée par un buquage (voir Boutique::commander).
 *
 * @property int $id
 * @property string $uuid
 * @property int $pians_id
 * @property int $pg_id
 * @property Entite $entite
 * @property ?int $mouvement_id
 * @property ?int $remboursement_id
 * @property StatutBoutique $statut
 * @property int $montant_centimes
 * @property ?Carbon $livraison_estimee_le
 * @property ?string $lieu_livraison
 * @property Carbon $passee_le
 * @property ?Carbon $livree_le
 * @property ?Carbon $annulee_le
 * @property ?int $annulee_par_pg_id
 * @property ?string $motif_annulation
 */
class BoutiqueCommande extends Model
{
    protected $table = 'boutique_commandes';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'entite' => Entite::class,
            'statut' => StatutBoutique::class,
            'montant_centimes' => 'integer',
            'livraison_estimee_le' => 'date',
            'passee_le' => 'datetime',
            'livree_le' => 'datetime',
            'annulee_le' => 'datetime',
        ];
    }

    public function pians(): BelongsTo
    {
        return $this->belongsTo(Pians::class, 'pians_id');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Pg::class, 'pg_id');
    }

    public function lignes(): HasMany
    {
        return $this->hasMany(BoutiqueLigne::class, 'commande_id')->orderBy('id');
    }

    /** Le buquage dans le journal de l'entité (autre base : pas de relation Eloquent). */
    public function buquage(): ?Mouvement
    {
        return $this->mouvement_id ? Mouvement::de($this->entite)->find($this->mouvement_id) : null;
    }

    public function nombreDArticles(): int
    {
        return (int) $this->lignes->sum('quantite');
    }
}
