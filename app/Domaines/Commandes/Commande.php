<?php

namespace App\Domaines\Commandes;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Pians\Pians;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Un ticket de commande (§ 5) : « B-042 », payé par un buquage, à retirer au
 * comptoir. Elle ne touche jamais à l'argent : voir Commandes::prendre et
 * Commandes::annuler, qui passent par le journal comptable.
 *
 * @property int $id
 * @property string $uuid
 * @property int $pians_id
 * @property Carbon $jour
 * @property int $numero
 * @property string $ticket
 * @property int $pg_id
 * @property int $pris_par_pg_id
 * @property Entite $entite
 * @property ?int $mouvement_id
 * @property ?int $remboursement_id
 * @property StatutCommande $statut
 * @property int $montant_centimes
 * @property Carbon $prise_le
 * @property ?Carbon $en_preparation_le
 * @property ?Carbon $prete_le
 * @property ?Carbon $retiree_le
 * @property ?Carbon $annulee_le
 * @property ?int $annulee_par_pg_id
 * @property ?string $motif_annulation
 */
class Commande extends Model
{
    protected $table = 'commandes';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'entite' => Entite::class,
            'statut' => StatutCommande::class,
            'jour' => 'date',
            'montant_centimes' => 'integer',
            'prise_le' => 'datetime',
            'en_preparation_le' => 'datetime',
            'prete_le' => 'datetime',
            'retiree_le' => 'datetime',
            'annulee_le' => 'datetime',
        ];
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Pians::class, 'pians_id');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Pg::class, 'pg_id');
    }

    public function preneur(): BelongsTo
    {
        return $this->belongsTo(Pg::class, 'pris_par_pg_id');
    }

    public function lignes(): HasMany
    {
        return $this->hasMany(CommandeLigne::class, 'commande_id')->orderBy('id');
    }

    /** Le buquage dans le journal de l'entité (autre base : pas de relation Eloquent). */
    public function buquage(): ?Mouvement
    {
        return $this->mouvement_id ? Mouvement::de($this->entite)->find($this->mouvement_id) : null;
    }

    public function scopeEnCours(Builder $requete): Builder
    {
        return $requete->whereIn('statut', array_map(fn (StatutCommande $s) => $s->value, StatutCommande::enCoursListe()));
    }

    /** Minutes d'attente depuis la prise de commande, tant que le client n'a rien reçu. */
    public function attenteMinutes(): int
    {
        $fin = $this->prete_le ?? $this->retiree_le ?? $this->annulee_le ?? now();

        return (int) $this->prise_le->diffInMinutes($fin, true);
    }

    /** Le nombre total de consos du ticket (« 3 burgers »). */
    public function nombreDeConsos(): int
    {
        return (int) $this->lignes->sum('quantite');
    }
}
