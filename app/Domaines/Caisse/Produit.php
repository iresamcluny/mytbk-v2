<?php

namespace App\Domaines\Caisse;

use App\Domaines\Argent\LigneBuquage;
use App\Domaines\Argent\Montant;
use App\Domaines\Pians\Pians;
use App\Domaines\Repro\TarifRepro;
use App\Domaines\Stock\ArticleStock;
use Database\Factories\ProduitFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Une conso vendue par un bar (§ 5 bis) : une tuile de la caisse.
 *
 * Jamais supprimée une fois vendue : on la masque (actif = false).
 * Le prix et le degré au moment de la vente sont recopiés dans chaque ligne
 * de buquage, donc changer le prix ne touche pas l'historique.
 *
 * @property int $id
 * @property int $pians_id
 * @property ?int $groupe_id
 * @property ?int $groupe_prix_id
 * @property string $nom
 * @property int $prix_centimes
 * @property int $degre_dixiemes
 * @property ?int $volume_cl
 * @property ?string $mots_cles
 * @property ?string $couleur
 * @property ?string $image chemin du fichier (hors du dossier public), voir ImagesConso
 * @property ?string $touche
 * @property bool $favori
 * @property bool $actif
 * @property int $ordre
 */
class Produit extends Model
{
    /** @use HasFactory<ProduitFactory> */
    use HasFactory;

    protected static function newFactory(): ProduitFactory
    {
        return ProduitFactory::new();
    }

    protected $table = 'produits';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'prix_centimes' => 'integer',
            'degre_dixiemes' => 'integer',
            'volume_cl' => 'integer',
            'favori' => 'boolean',
            'actif' => 'boolean',
        ];
    }

    public function pians(): BelongsTo
    {
        return $this->belongsTo(Pians::class, 'pians_id');
    }

    public function groupe(): BelongsTo
    {
        return $this->belongsTo(GroupeProduits::class, 'groupe_id');
    }

    public function groupePrix(): BelongsTo
    {
        return $this->belongsTo(GroupePrix::class, 'groupe_prix_id');
    }

    /** Les articles de stock consommés à chaque vente (pivot : quantite). */
    public function articles(): BelongsToMany
    {
        return $this->belongsToMany(ArticleStock::class, 'produit_articles', 'produit_id', 'article_id')->withPivot('quantite');
    }

    /** Les consos proposées en caisse par ce bar, dans l'ordre d'affichage. */
    public function scopeEnVente(Builder $requete, Pians $bar): Builder
    {
        return $requete->where('pians_id', $bar->id)->where('actif', true)
            // Repro retiré à ce bar : ses lignes ne restent pas en vente comme des consos.
            ->unless($bar->repro, fn (Builder $q) => $q->whereNotIn('id', TarifRepro::where('pians_id', $bar->id)->whereNotNull('produit_id')->select('produit_id')))
            ->orderBy('ordre')->orderBy('nom');
    }

    public function estAlcoolisee(): bool
    {
        return $this->degre_dixiemes > 0;
    }

    /** D'après son nom, la conso est servie à la tireuse : c'est le fût qui se décompte. */
    public function ressembleAUnePression(): bool
    {
        return preg_match('/\b(pression|pinte|demi|girafe|f[uû]t)\b/iu', $this->nom) === 1;
    }

    public function prixAffiche(): string
    {
        return Montant::formater($this->prix_centimes);
    }

    /** L'adresse de l'image de la tuile, ou null. La version change avec l'image (cache du navigateur). */
    public function adresseImage(): ?string
    {
        return $this->image ? route('consos.image', ['produit' => $this->id, 'v' => substr(md5($this->image), 0, 8)]) : null;
    }

    public function enLigne(int $quantite): LigneBuquage
    {
        return new LigneBuquage(
            produitId: $this->id,
            libelle: $this->nom,
            quantite: $quantite,
            prixUnitaireCentimes: $this->prix_centimes,
            degreDixiemes: $this->degre_dixiemes,
            volumeCl: $this->volume_cl,
        );
    }
}
