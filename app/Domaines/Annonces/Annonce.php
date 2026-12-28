<?php

namespace App\Domaines\Annonces;

use App\Domaines\Amphis\Horloge;
use App\Domaines\Annuaire\Pg;
use Database\Factories\AnnonceFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * Une annonce (texte + images). Toute la logique est dans Annonces (le
 * service) : ce modèle décrit, et répond « en ligne ? » (enLigne, scopeEnLigne).
 *
 * @property int $id
 * @property string $titre
 * @property ?string $texte
 * @property bool $importante
 * @property StatutAnnonce $statut
 * @property ?Carbon $debut_le
 * @property ?Carbon $fin_le
 * @property ?Carbon $publiee_le
 * @property int $auteur_pg_id
 * @property bool $tous_les_pg
 * @property bool $notifier
 * @property ?Carbon $notification_envoyee_le
 */
class Annonce extends Model
{
    /** @use HasFactory<AnnonceFactory> */
    use HasFactory;

    protected static function newFactory(): AnnonceFactory
    {
        return AnnonceFactory::new();
    }

    protected $table = 'annonces';

    protected $guarded = ['id'];

    /** La base a ces valeurs par défaut ; le modèle les connaît aussi, juste après sa création. */
    protected $attributes = ['tous_les_pg' => true, 'notifier' => false];

    protected function casts(): array
    {
        return [
            'statut' => StatutAnnonce::class,
            'importante' => 'boolean',
            'debut_le' => 'datetime',
            'fin_le' => 'datetime',
            'publiee_le' => 'datetime',
            'tous_les_pg' => 'boolean',
            'notifier' => 'boolean',
            'notification_envoyee_le' => 'datetime',
        ];
    }

    public function auteur(): BelongsTo
    {
        return $this->belongsTo(Pg::class, 'auteur_pg_id');
    }

    public function images(): HasMany
    {
        return $this->hasMany(AnnonceImage::class)->orderBy('ordre')->orderBy('id')->chaperone('annonce');
    }

    public function cibles(): HasMany
    {
        return $this->hasMany(CibleAnnonce::class, 'annonce_id');
    }

    /** Publiée, commencée et pas finie : ce que voient les PG. */
    public function scopeEnLigne(Builder $requete): Builder
    {
        return $requete->where('statut', StatutAnnonce::Publiee->value)
            ->where(fn (Builder $q) => $q->whereNull('debut_le')->orWhere('debut_le', '<=', now()))
            ->where(fn (Builder $q) => $q->whereNull('fin_le')->orWhere('fin_le', '>', now()));
    }

    public function enLigne(): bool
    {
        return $this->statut === StatutAnnonce::Publiee
            && ($this->debut_le === null || $this->debut_le->lte(now()))
            && ($this->fin_le === null || $this->fin_le->gt(now()));
    }

    /** Publiée mais pas encore commencée. */
    public function planifiee(): bool
    {
        return $this->statut === StatutAnnonce::Publiee && $this->debut_le !== null && $this->debut_le->gt(now());
    }

    /** Publiée mais finie. */
    public function terminee(): bool
    {
        return $this->statut === StatutAnnonce::Publiee && $this->fin_le !== null && $this->fin_le->lte(now());
    }

    /** L'état tel qu'on le dit à ceux qui gèrent : « En ligne », « Planifiée », « Terminée »… */
    public function etatAffiche(): string
    {
        return match (true) {
            $this->planifiee() => 'Planifiée',
            $this->terminee() => 'Terminée',
            $this->enLigne() => 'En ligne',
            default => $this->statut->libelle(),
        };
    }

    /** Le texte en HTML sûr : du Markdown simple, jamais de HTML saisi, jamais de lien « javascript: ». */
    public function texteHtml(): HtmlString
    {
        return self::enHtml((string) $this->texte);
    }

    public static function enHtml(string $texte): HtmlString
    {
        return new HtmlString(Str::markdown($texte, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 10,
            // Un simple retour à la ligne se voit : c'est ce qu'attend celui qui écrit sans connaître Markdown.
            'renderer' => ['soft_break' => "<br>\n"],
        ]));
    }

    /** Une date d'annonce à l'heure de l'école, pour un champ « datetime-local » (vide si pas de date). */
    public static function versChamp(?Carbon $instant): string
    {
        return $instant ? Horloge::afficher($instant, 'Y-m-d\TH:i') : '';
    }

    /** Un champ « datetime-local » → un instant (null si vide ou illisible). */
    public static function depuisChamp(?string $champ): ?Carbon
    {
        $champ = trim((string) $champ);
        if ($champ === '' || ! str_contains($champ, 'T')) {
            return null;
        }
        [$date, $heure] = explode('T', $champ, 2);
        $instant = Horloge::depuisLocal($date, substr($heure, 0, 5));

        return $instant ? Carbon::instance($instant) : null;
    }
}
