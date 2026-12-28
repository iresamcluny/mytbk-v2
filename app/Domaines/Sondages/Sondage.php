<?php

namespace App\Domaines\Sondages;

use App\Domaines\Amphis\Horloge;
use App\Domaines\Annuaire\Pg;
use Database\Factories\SondageFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Un sondage (§ 5 quater). Toute la logique est dans Sondages (le service) :
 * ce modèle ne fait que décrire et répondre « en cours ? terminé ? ».
 *
 * @property int $id
 * @property string $titre
 * @property ?string $description
 * @property int $createur_pg_id
 * @property bool $choix_multiple
 * @property FormatReponse $format
 * @property bool $autre_possible
 * @property bool $facultatif
 * @property bool $anonyme
 * @property bool $resultats_en_direct
 * @property bool $vote_modifiable
 * @property bool $obligatoire
 * @property bool $tous_les_pg
 * @property ?Carbon $cloture_le
 * @property StatutSondage $statut
 * @property ?string $motif_decision
 * @property ?Carbon $propose_le
 * @property ?Carbon $publie_le
 * @property ?int $decide_par_pg_id
 * @property ?int $obligation_acceptee_par_pg_id
 * @property ?Carbon $cloture_anticipee_le
 * @property ?Carbon $donnees_purgees_le
 * @property ?array{votants: int, vises: int, hors_delai: int} $totaux_purges
 * @property int $votants_oublies
 */
class Sondage extends Model
{
    /** @use HasFactory<SondageFactory> */
    use HasFactory;

    /**
     * Les dates saisies et affichées sont à l'heure de l'asso, alors que le
     * serveur compte en UTC : sans ça, « clôture à 23 h » serait 1 h ou 2 h trop tôt.
     */
    public const FUSEAU = 'Europe/Paris';

    protected static function newFactory(): SondageFactory
    {
        return SondageFactory::new();
    }

    protected $table = 'sondages';

    protected $guarded = ['id'];

    /** La base a ces valeurs par défaut ; le modèle les connaît aussi, juste après sa création. */
    protected $attributes = ['format' => 'choix', 'autre_possible' => false, 'facultatif' => false, 'votants_oublies' => 0];

    protected function casts(): array
    {
        return [
            'statut' => StatutSondage::class,
            'choix_multiple' => 'boolean',
            'format' => FormatReponse::class,
            'autre_possible' => 'boolean',
            'facultatif' => 'boolean',
            'anonyme' => 'boolean',
            'resultats_en_direct' => 'boolean',
            'vote_modifiable' => 'boolean',
            'obligatoire' => 'boolean',
            'tous_les_pg' => 'boolean',
            'cloture_le' => 'datetime',
            'propose_le' => 'datetime',
            'publie_le' => 'datetime',
            'cloture_anticipee_le' => 'datetime',
            'donnees_purgees_le' => 'datetime',
            'rappel_envoye_le' => 'datetime',
            'blocage_annonce_le' => 'datetime',
            'totaux_purges' => 'array',
        ];
    }

    // --- Relations ---------------------------------------------------------

    public function createur(): BelongsTo
    {
        return $this->belongsTo(Pg::class, 'createur_pg_id');
    }

    public function choix(): HasMany
    {
        return $this->hasMany(ChoixSondage::class, 'sondage_id')->orderBy('position');
    }

    public function cibles(): HasMany
    {
        return $this->hasMany(CibleSondage::class, 'sondage_id');
    }

    public function dispenses(): HasMany
    {
        return $this->hasMany(DispenseSondage::class, 'sondage_id');
    }

    // --- États -------------------------------------------------------------

    public function estPublie(): bool
    {
        return $this->statut === StatutSondage::Publie;
    }

    /** En cours : publié et la clôture n'est pas passée. On peut voter « dans les temps ». */
    public function estOuvert(): bool
    {
        return $this->estPublie() && $this->cloture_le !== null && $this->cloture_le->isFuture();
    }

    /** Publié et clôturé : résultats figés, un vote tardif ne compte plus. */
    public function estClos(): bool
    {
        return $this->estPublie() && $this->cloture_le !== null && ! $this->cloture_le->isFuture();
    }

    // --- Dates à l'heure de l'asso ----------------------------------------

    /** « 14/12/2026 à 23:00 », à l'heure de l'asso. */
    public function afficherDate(?Carbon $date): string
    {
        return $date ? $date->copy()->timezone(self::FUSEAU)->format('d/m/Y \à H:i') : '—';
    }

    /** Pour un champ « datetime-local » (2026-12-14T23:00). */
    public function clotureDansUnChamp(): string
    {
        return $this->cloture_le ? $this->cloture_le->copy()->timezone(self::FUSEAU)->format('Y-m-d\TH:i') : '';
    }

    /** Lit un champ « datetime-local » saisi à l'heure de l'asso. */
    public static function dateDepuisUnChamp(?string $saisie): ?Carbon
    {
        $saisie = trim((string) $saisie);
        if ($saisie === '') {
            return null;
        }

        try {
            $date = Carbon::parse($saisie, self::FUSEAU)->utc();
        } catch (\Throwable) {
            throw new SondageRefuse('Date de clôture illisible.');
        }
        if ($date->year > Horloge::DERNIERE_ANNEE) {
            throw new SondageRefuse('Cette date de clôture est trop lointaine : vérifie l’année.');
        }

        return $date;
    }

    // --- Requêtes ----------------------------------------------------------

    /** @param  Builder<Sondage>  $requete */
    public function scopePublies(Builder $requete): Builder
    {
        return $requete->where('statut', StatutSondage::Publie->value);
    }
}
