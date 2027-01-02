<?php

namespace App\Domaines\Annuaire;

use App\Domaines\Argent\Entite;
use App\Domaines\Droits\AppartenancesEnMemoire;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Permission;
use App\Domaines\Notifications\NotificationsPush;
use App\Domaines\Notifications\TypeNotification;
use App\Domaines\Pians\Pians;
use Database\Factories\PgFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use NotificationChannels\WebPush\HasPushSubscriptions;
use NotificationChannels\WebPush\WebPushChannel;

/**
 * Un PG : une personne, et son compte MyTBK.
 *
 * Les droits ne sont PAS des colonnes : ils viennent des rôles (MembreRole).
 * Les soldes ne sont PAS ici : ils sont dans le journal comptable de chaque
 * entité (App\Domaines\Argent\Journal).
 *
 * @property int $id
 * @property ?string $prenom
 * @property ?string $nom
 * @property ?string $buque
 * @property ?string $fams
 * @property ?string $promo
 * @property ?string $tbk
 * @property ?string $email
 * @property ?string $identifiant
 * @property ?string $telephone Facultatif, voir Telephone
 * @property bool $telephone_masque Le PG ne veut pas l'afficher dans l'annuaire
 * @property EtatCompte $etat
 * @property ?string $motif_etat
 * @property bool $zk_asso Compte Asso bloqué, voir estZk
 * @property ?string $motif_zk_asso
 * @property bool $zk_mp Compte MP bloqué, voir estZk
 * @property ?string $motif_zk_mp
 * @property ?Carbon $expire_le
 * @property bool $avec_alcool
 * @property ?Carbon $sans_alcool_jusqu_au
 * @property ?int $personne_confiance_id
 * @property ?int $sans_alcool_impose_par_id
 * @property ?int $poids_kg
 * @property ?string $sexe
 * @property ?Carbon $profil_alcool_modifie_le
 * @property ?string $pin_hmac
 * @property ?int $pin_longueur
 * @property ?Carbon $anonymise_le Identité effacée (RGPD), voir DonneesPersonnelles
 */
class Pg extends Authenticatable
{
    /** @use HasFactory<PgFactory> */
    use HasFactory, HasPushSubscriptions, Notifiable;

    protected static function newFactory(): PgFactory
    {
        return PgFactory::new();
    }

    protected $table = 'pg';

    protected $fillable = [
        'prenom', 'nom', 'buque', 'fams', 'promo', 'tbk', 'email', 'identifiant', 'password',
        'etat', 'motif_etat', 'zk_asso', 'motif_zk_asso', 'zk_mp', 'motif_zk_mp', 'expire_le', 'avec_alcool', 'sans_alcool_jusqu_au', 'personne_confiance_id', 'sans_alcool_impose_par_id', 'ancien_id', 'import_id',
    ];

    // poids_kg, sexe et profil_alcool_modifie_le ne sont jamais en masse : seul ProfilCorporel les écrit.

    protected $hidden = ['password', 'remember_token', 'pin_hmac'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'etat' => EtatCompte::class,
            'zk_asso' => 'boolean',
            'zk_mp' => 'boolean',
            'expire_le' => 'date',
            'avec_alcool' => 'boolean',
            'telephone_masque' => 'boolean',
            'notifications_mail' => 'boolean',
            'notifications_coupees' => 'array',
            'notifications_buquage' => 'boolean',
            'caisse_comme_d_habitude' => 'boolean',
            'caisse_en_ce_moment' => 'boolean',
            'accueil_raccourcis' => 'array',
            'accueil_blocs_caches' => 'array',
            'sans_alcool_jusqu_au' => 'datetime',
            'poids_kg' => 'integer',
            'profil_alcool_modifie_le' => 'datetime',
            'pin_genere_le' => 'datetime',
            'derniere_connexion_le' => 'datetime',
            'anonymise_le' => 'datetime',
        ];
    }

    // --- ZK (blocage), compte par compte -------------------------------------

    /** Ce compte (Asso ou MP) est-il ZK, c'est-à-dire bloqué ? L'autre compte n'y est pour rien. */
    public function estZk(Entite $entite): bool
    {
        return (bool) $this->{$entite->colonneZk()};
    }

    public function motifZk(Entite $entite): ?string
    {
        return $this->{$entite->colonneMotifZk()};
    }

    /** @return list<Entite> les comptes ZK de ce PG */
    public function comptesZk(): array
    {
        return array_values(array_filter(Entite::cases(), fn (Entite $e) => $this->estZk($e)));
    }

    /** PG actif et pas ZK sur ce compte (sans compte précisé : ZK sur aucun des deux). */
    public function estActifSansZk(?Entite $entite = null): bool
    {
        return $this->etat === EtatCompte::Actif
            && ($entite ? ! $this->estZk($entite) : $this->comptesZk() === []);
    }

    /** La même règle qu'estActifSansZk, pour une requête. */
    public function scopeActifSansZk(Builder $requete, ?Entite $entite = null): Builder
    {
        $requete->where('etat', EtatCompte::Actif->value);
        foreach ($entite ? [$entite] : Entite::cases() as $e) {
            $requete->where($e->colonneZk(), false);
        }

        return $requete;
    }

    /** « Actif », « Bloqué (ZK) », « Désactivé »… vu depuis un compte ; sans compte précisé, « Bloqué (ZK Asso) ». */
    public function libelleEtat(?Entite $entite = null): string
    {
        if ($this->estActifSansZk($entite) || $this->etat !== EtatCompte::Actif) {
            return $this->etat->libelle();
        }

        return $entite ? 'Bloqué (ZK)' : 'Bloqué (ZK '.implode(' et ', array_map(fn (Entite $e) => $e->libelle(), $this->comptesZk())).')';
    }

    // --- Notifications -----------------------------------------------------

    /**
     * Où part une notification de MyTBK : dans le site (bandeau d'accueil),
     * par mail seulement si le PG l'a demandé dans Mon compte, et en push sur
     * chaque appareil où il les a activées (NotificationsPush). Rien du tout
     * si le PG a coupé cette famille de notifications dans Mon compte.
     * Les mails de sécurité (changement d'adresse, mot de passe oublié,
     * bienvenue) ne passent pas par là : ils restent des mails.
     *
     * @return list<string>
     */
    public function canauxDeNotification(?TypeNotification $type = null): array
    {
        if ($type !== null && ! $this->veutLesNotifications($type)) {
            return [];
        }

        $canaux = ['database'];
        if ($this->notifications_mail && $this->email) {
            $canaux[] = 'mail';
        }
        if (NotificationsPush::actives() && $this->pushSubscriptions()->exists()) {
            $canaux[] = WebPushChannel::class;
        }

        return $canaux;
    }

    /** « Mot de passe oublié » : le mail du site, par la file (appelé par Laravel). */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new MotDePasseOublieNotification($token));
    }

    /** Le PG n'a pas coupé cette famille de notifications (Mon compte). */
    public function veutLesNotifications(TypeNotification $type): bool
    {
        if ($type === TypeNotification::Buquage) {
            return (bool) $this->notifications_buquage;
        }

        return ! in_array($type->value, $this->notifications_coupees ?? [], true);
    }

    // --- Affichage ---------------------------------------------------------

    /** « Machin 92-123 Cl225 », ou « Prénom Nom » s'il n'a pas de buque. */
    public function nomAffiche(): string
    {
        if ($this->anonymise_le) {
            return 'Compte anonymisé n° '.$this->id;
        }

        if ($this->buque) {
            return trim($this->buque.' '.$this->fams.' '.$this->tbk.$this->promo);
        }

        return trim($this->prenom.' '.$this->nom);
    }

    /**
     * Le même nom pour une page : la fam's 156 y a sa police (Fams156). Déjà
     * échappé, à afficher avec {{ }}, seul ; dans une phrase, `Fams156::phrase()`.
     */
    public function nomEnHtml(): HtmlString
    {
        if ($this->anonymise_le || ! $this->buque) {
            return new HtmlString(e($this->nomAffiche()));
        }

        return new HtmlString(trim(e($this->buque).' '.Fams156::fams($this->fams).' '.e($this->tbk.$this->promo)));
    }

    /** La prom's avec son tabagn's devant : « Cl225 ». */
    public function promsAvecTbk(): string
    {
        return $this->promo ? $this->tbk.$this->promo : '';
    }

    /** « Machin 92-123 », ou le prénom s'il n'a pas de buque (salut de l'accueil), déjà échappé. */
    public function buqueEtFams(): HtmlString
    {
        return new HtmlString($this->buque ? trim(e($this->buque).' '.Fams156::fams($this->fams)) : e($this->prenom));
    }

    public function initiales(): string
    {
        if ($this->anonymise_le) {
            return '–';
        }

        // Un PG repris de l'ancien Buqueur peut n'avoir ni prénom ni nom.
        if (! $this->prenom && ! $this->nom) {
            return Str::upper(Str::substr((string) $this->buque, 0, 2));
        }

        return Str::upper(Str::substr((string) $this->prenom, 0, 1).Str::substr((string) $this->nom, 0, 1));
    }

    // --- Relations ---------------------------------------------------------

    public function groupes(): BelongsToMany
    {
        return $this->belongsToMany(Groupe::class, 'groupe_pg', 'pg_id', 'groupe_id');
    }

    public function personneDeConfiance(): BelongsTo
    {
        return $this->belongsTo(self::class, 'personne_confiance_id');
    }

    public function appartenances(): HasMany
    {
        return $this->hasMany(MembreRole::class, 'pg_id');
    }

    // --- Droits ------------------------------------------------------------

    /**
     * A-t-il cette permission ? Si on précise un pian's ou une entité, seuls
     * comptent les rôles rattachés à ce pian's / cette entité (ou sans portée).
     */
    public function aLaPermission(Permission $permission, ?Pians $pians = null, ?Entite $entite = null): bool
    {
        return app(AppartenancesEnMemoire::class)
            ->de($this)
            ->contains(function (MembreRole $m) use ($permission, $pians, $entite) {
                if (! in_array($permission->value, $m->niveau->permissions, true)) {
                    return false;
                }
                if ($pians && $m->role->pians_id !== null && $m->role->pians_id !== $pians->id) {
                    return false;
                }
                if ($entite && $m->role->entite !== null && $m->role->entite !== $entite) {
                    return false;
                }

                return true;
            });
    }

    /** Sert-il en caisse quelque part ? (Pour lui montrer ses préférences de caisse dans « Mon compte ».) */
    public function aAccesCaisse(): bool
    {
        return $this->aLaPermission(Permission::Buquer);
    }

    public function estAdminIresam(): bool
    {
        return $this->aLaPermission(Permission::AdminIresam);
    }

    /** @return Collection<int, MembreRole> tous les rôles du PG */
    public function tousSesRoles(): Collection
    {
        return app(AppartenancesEnMemoire::class)->de($this)->sortBy('role.nom')->values();
    }

    /** @return Collection<int, MembreRole> les rôles qui ont des outils, pour le sélecteur du mode service */
    public function rolesPourModeService(): Collection
    {
        return $this->tousSesRoles()->filter(fn (MembreRole $m) => $m->donneUnModeService())->values();
    }

    /** La recherche commune à toutes les barres de recherche : voir RecherchePg. */
    public function scopeRecherche(Builder $requete, ?string $texte, bool $avecEmail = true): Builder
    {
        return RecherchePg::appliquer($requete, $texte, $avecEmail);
    }
}
