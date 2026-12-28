<?php

namespace App\Domaines\Ciblage;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Groupe;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Droits\Role;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Requete;
use Illuminate\Support\Facades\DB;

/**
 * « Qui est visé ? » : la même réponse pour les sondages, les annonces et les
 * plages d'amphi. Un contenu s'adresse à tout le monde (tous_les_pg), ou à des
 * cibles (promos, groupes, rôles, niveaux) ; un PG est visé s'il correspond à
 * au moins une.
 *
 * Les cibles sont des lignes (type, valeur) dans une table propre à chaque
 * contenu. Partout, $cibles = ces lignes (modèles ou objets avec type et valeur).
 */
class Ciblage
{
    /** Ce PG correspond-il à au moins une cible ? (Doit rester d'accord avec filtrer et contraindre.) */
    public function vise(Pg $pg, iterable $cibles): bool
    {
        $groupes = null;
        $roles = null;
        $niveaux = null;
        foreach ($cibles as $cible) {
            $trouve = match ($cible->type) {
                TypeCible::Promo => (string) $pg->promo === $cible->valeur,
                TypeCible::Groupe => in_array($cible->valeur, $groupes ??= DB::table('groupe_pg')->where('pg_id', $pg->id)->pluck('groupe_id')->map(fn ($id) => (string) $id)->all(), true),
                TypeCible::Role => in_array($cible->valeur, $roles ??= DB::table('membres_role')->where('pg_id', $pg->id)->pluck('role_id')->map(fn ($id) => (string) $id)->all(), true),
                TypeCible::Niveau => in_array($cible->valeur, $niveaux ??= $this->niveauxDe($pg->id)->pluck('niveaux.nom')->all(), true),
            };
            if ($trouve) {
                return true;
            }
        }

        return false;
    }

    private function niveauxDe(int $pgId): Requete
    {
        return DB::table('membres_role')->join('niveaux', 'niveaux.id', '=', 'membres_role.niveau_id')->where('membres_role.pg_id', $pgId);
    }

    /**
     * Les PG visés : pour compter, prévenir, exporter. Les comptes désactivés,
     * archivés, temporaires et anonymisés ne sont jamais visés.
     *
     * @return Builder<Pg>
     */
    public function pgVises(bool $tous, iterable $cibles): Builder
    {
        $requete = Pg::query()
            ->whereIn('etat', [EtatCompte::Actif->value, EtatCompte::Bloque->value])
            ->whereNull('expire_le')
            ->whereNull('anonymise_le');

        if ($tous) {
            return $requete;
        }

        $parType = collect($cibles)->groupBy(fn ($c) => $c->type->value);
        $valeurs = fn (TypeCible $type) => $parType->get($type->value, collect())->pluck('valeur')->all();

        return $requete->where(function (Builder $q) use ($parType, $valeurs) {
            $q->whereRaw('1 = 0');
            if ($parType->has('promo')) {
                $q->orWhereIn('promo', $valeurs(TypeCible::Promo));
            }
            if ($parType->has('groupe')) {
                $q->orWhereIn('id', DB::table('groupe_pg')->whereIn('groupe_id', $valeurs(TypeCible::Groupe))->select('pg_id'));
            }
            if ($parType->has('role')) {
                $q->orWhereIn('id', DB::table('membres_role')->whereIn('role_id', $valeurs(TypeCible::Role))->select('pg_id'));
            }
            if ($parType->has('niveau')) {
                $q->orWhereIn('id', DB::table('membres_role')->join('niveaux', 'niveaux.id', '=', 'membres_role.niveau_id')
                    ->whereIn('niveaux.nom', $valeurs(TypeCible::Niveau))->select('membres_role.pg_id'));
            }
        });
    }

    /**
     * Restreint une requête de contenus (colonne tous_les_pg) à ceux qui
     * visent ce PG, en une seule requête : sert à chaque page pour les annonces.
     *
     * @param  string  $table  la table des cibles
     * @param  string  $cle  sa colonne qui désigne le contenu
     * @param  string  $contenu  la colonne « id » du contenu (« annonces.id »)
     */
    public function contraindre(Builder $requete, Pg $pg, string $table, string $cle, string $contenu): Builder
    {
        return $requete->where(fn (Builder $q) => $q->where('tous_les_pg', true)
            ->orWhereExists(fn (Requete $e) => $e->from($table)->whereColumn("$table.$cle", $contenu)
                ->where(fn (Requete $c) => $c
                    ->where(fn (Requete $x) => $x->where('type', TypeCible::Promo->value)->where('valeur', (string) $pg->promo))
                    ->orWhere(fn (Requete $x) => $x->where('type', TypeCible::Groupe->value)
                        ->whereIn('valeur', DB::table('groupe_pg')->where('pg_id', $pg->id)->select('groupe_id')))
                    ->orWhere(fn (Requete $x) => $x->where('type', TypeCible::Role->value)
                        ->whereIn('valeur', DB::table('membres_role')->where('pg_id', $pg->id)->select('role_id')))
                    ->orWhere(fn (Requete $x) => $x->where('type', TypeCible::Niveau->value)
                        ->whereIn('valeur', $this->niveauxDe($pg->id)->select('niveaux.nom'))))));
    }

    /**
     * Nettoie des cibles saisies (doublons et vides écartés) et vérifie qu'elles existent.
     *
     * @param  list<array{type: string, valeur: string|int}>  $brut
     * @return list<array{type: string, valeur: string}>
     *
     * @throws CibleRefusee
     */
    public function valides(array $brut): array
    {
        $cibles = [];
        foreach ($brut as $cible) {
            $type = TypeCible::tryFrom((string) ($cible['type'] ?? ''));
            $valeur = trim((string) ($cible['valeur'] ?? ''));
            if (! $type || $valeur === '') {
                continue;
            }
            $existe = match ($type) {
                TypeCible::Promo => Pg::query()->where('promo', $valeur)->exists(),
                TypeCible::Groupe => DB::table('groupes')->where('id', $valeur)->exists(),
                TypeCible::Role => DB::table('roles')->where('id', $valeur)->exists(),
                TypeCible::Niveau => DB::table('niveaux')->where('nom', $valeur)->exists(),
            };
            if (! $existe) {
                throw new CibleRefusee('Une des cibles n’existe pas (promo, groupe, rôle ou niveau).');
            }
            $cibles[$type->value.'-'.$valeur] = ['type' => $type->value, 'valeur' => $valeur];
        }

        return array_values($cibles);
    }

    /** Ce qu'on peut cocher dans « Qui est visé ? ». */
    public function possibles(): array
    {
        return [
            'promos' => Pg::query()->whereNotNull('promo')->distinct()->orderByDesc('promo')->pluck('promo'),
            'groupes' => Groupe::query()->orderBy('nom')->get(['id', 'nom']),
            'roles' => Role::query()->orderBy('nom')->get(['id', 'nom']),
            'niveaux' => DB::table('niveaux')->distinct()->orderBy('nom')->pluck('nom'),
        ];
    }

    /** « Tout le monde » ou « promo 225, groupe Gala, rôle bb, les chef² ». */
    public function decrire(bool $tous, iterable $cibles): string
    {
        if ($tous) {
            return 'Tout le monde';
        }

        $noms = [];
        foreach ($cibles as $cible) {
            $noms[] = match ($cible->type) {
                TypeCible::Promo => 'promo '.$cible->valeur,
                TypeCible::Groupe => 'groupe '.(Groupe::find($cible->valeur)?->nom ?? '?'),
                TypeCible::Role => 'rôle '.(Role::find($cible->valeur)?->nom ?? '?'),
                TypeCible::Niveau => 'les '.$cible->valeur,
            };
        }

        return implode(', ', $noms) ?: 'Personne (aucune cible choisie)';
    }
}
