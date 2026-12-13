<?php

namespace App\Domaines\Annuaire;

use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Role;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * L'annuaire : qui est dans quel rôle, et qui est cette personne.
 *
 * Un rôle sans aucun droit (une ancienne « boquette ») y apparaît comme les
 * autres : le grade du PG dans le rôle est son niveau (chef², boul'ss…).
 * Lecture seule : on change les membres dans la gestion des rôles.
 *
 * La recherche est une seule barre : rôles et personnes classés par
 * pertinence (« fo » : Foy's avant un nom qui contient « fo »).
 */
class Repertoire
{
    public const PERTINENCE = 'pertinence';

    public const PAR_GRADE = 'grade';

    public const PAR_PROMO = 'promo';

    private const MAX_RESULTATS = 12;

    /**
     * Tous les rôles, par nom, avec leurs membres triés (liste affichée sans recherche).
     *
     * @return Collection<int, Role>
     */
    public function roles(string $tri = self::PAR_GRADE): Collection
    {
        $roles = Role::query()->with(['membres.pg', 'membres.niveau'])->orderBy('nom')->get();

        foreach ($roles as $role) {
            $this->trierLesMembres($role, $tri);
        }

        return $roles;
    }

    /**
     * Résultats d'une recherche : rôles et personnes mélangés, du plus pertinent au moins pertinent.
     * Un rôle passe avant une personne à pertinence égale. Le tri « grade » ou « prom's » classe
     * les personnes (les rôles restent en tête) et les membres de chaque rôle.
     *
     * @return Collection<int, array{type: string, objet: Role|Pg, score: int}>
     */
    public function resultats(string $texte, string $tri = self::PERTINENCE): Collection
    {
        $mots = $this->mots($texte);
        if ($mots === []) {
            return collect();
        }

        $roles = Role::query()
            ->where(function (Builder $q) use ($mots) {
                foreach ($mots as $mot) {
                    $q->where('nom', 'like', "%$mot%");
                }
            })
            ->with(['membres.pg', 'membres.niveau'])
            ->get()
            ->map(function (Role $role) use ($mots, $tri) {
                $this->trierLesMembres($role, $tri);

                return ['type' => 'role', 'objet' => $role, 'score' => $this->scoreMini($mots, [[$role->nom, 1.0]])];
            });

        $personnes = Pg::query()
            ->whereNull('anonymise_le')
            ->where(function (Builder $q) use ($mots) {
                foreach ($mots as $mot) {
                    $q->where(function (Builder $q) use ($mot) {
                        $q->where('buque', 'like', "%$mot%")
                            ->orWhere('fams', 'like', "%$mot%")
                            ->orWhere('prenom', 'like', "%$mot%")
                            ->orWhere('nom', 'like', "%$mot%")
                            ->orWhere('promo', 'like', "%$mot%");
                    });
                }
            })
            ->with('appartenances.role', 'appartenances.niveau')
            ->limit(200)
            ->get()
            ->map(fn (Pg $pg) => [
                'type' => 'personne',
                'objet' => $pg,
                'score' => $this->scoreMini($mots, [[$pg->fams, 1.0], [$pg->buque, 1.0], [$pg->nom, 1.0], [$pg->prenom, 1.0], [$pg->promo, 0.6]]),
            ]);

        $parPertinence = fn (array $a, array $b) => ($b['score'] <=> $a['score'])
            ?: (($a['type'] === 'role' ? 0 : 1) <=> ($b['type'] === 'role' ? 0 : 1))
            ?: ($a['objet'] instanceof Pg && $b['objet'] instanceof Pg
                ? $this->comparerPromo($a['objet'], $b['objet'])
                : strcmp($this->nomDe($a['objet']), $this->nomDe($b['objet'])));

        if ($tri === self::PERTINENCE) {
            return $roles->concat($personnes)->sort($parPertinence)->take(self::MAX_RESULTATS)->values();
        }

        $personnes = $personnes->sort(fn (array $a, array $b) => $tri === self::PAR_PROMO
            ? ($this->comparerPromo($a['objet'], $b['objet']))
            : ($this->meilleurGrade($a['objet']) <=> $this->meilleurGrade($b['objet']) ?: $this->comparerPromo($a['objet'], $b['objet'])));

        return $roles->sort($parPertinence)->concat($personnes)->take(self::MAX_RESULTATS)->values();
    }

    private function trierLesMembres(Role $role, string $tri): void
    {
        $role->setRelation('membres', $role->membres
            ->filter(fn (MembreRole $m) => ! $m->pg->anonymise_le)
            ->sort(function (MembreRole $a, MembreRole $b) use ($tri) {
                $grade = $a->niveau->rang <=> $b->niveau->rang;
                $promo = $this->comparerPromo($a->pg, $b->pg);

                return $tri === self::PAR_PROMO ? ($promo ?: $grade) : ($grade ?: $promo);
            })->values());
    }

    /** Le grade le plus haut (rang le plus petit) de la personne dans un de ses rôles ; sans rôle, tout en bas. */
    private function meilleurGrade(Pg $pg): int
    {
        return $pg->appartenances->map(fn (MembreRole $m) => $m->niveau->rang)->min() ?? PHP_INT_MAX;
    }

    private function nomDe(Role|Pg $objet): string
    {
        return $objet instanceof Role ? $objet->nom : $objet->nomAffiche();
    }

    /** Prom's la plus récente d'abord, puis fam's, puis nom. */
    private function comparerPromo(Pg $a, Pg $b): int
    {
        return ((int) $b->promo <=> (int) $a->promo)
            ?: ((int) $a->fams <=> (int) $b->fams)
            ?: strcmp($a->nomAffiche(), $b->nomAffiche());
    }

    /** @return list<string> */
    private function mots(string $texte): array
    {
        return array_values(array_filter(preg_split('/\s+/', trim($texte)) ?: [], fn ($m) => $m !== ''));
    }

    /**
     * Pertinence d'un résultat : chaque mot doit être trouvé dans un champ ; on garde le moins bon des mots.
     * Champ égal au mot = 100, commence par = 90, un mot du champ commence par = 70, contient = 40.
     * Un champ « secondaire » (poids < 1) compte moins (ex. la prom's).
     *
     * @param  list<string>  $mots
     * @param  list<array{0: ?string, 1: float}>  $champs
     */
    private function scoreMini(array $mots, array $champs): int
    {
        $pire = 100;
        foreach ($mots as $mot) {
            $meilleur = 0;
            foreach ($champs as [$valeur, $poids]) {
                $meilleur = max($meilleur, (int) round($this->scoreChamp((string) $valeur, $mot) * $poids));
            }
            $pire = min($pire, $meilleur);
        }

        return $pire;
    }

    private function scoreChamp(string $champ, string $mot): int
    {
        $champ = $this->simplifier($champ);
        $mot = $this->simplifier($mot);
        if ($champ === '' || $mot === '') {
            return 0;
        }
        if ($champ === $mot) {
            return 100;
        }
        if (str_starts_with($champ, $mot)) {
            return 90;
        }
        foreach (preg_split('/[^a-z0-9]+/', $champ) ?: [] as $morceau) {
            if ($morceau !== '' && str_starts_with($morceau, $mot)) {
                return 70;
            }
        }

        return str_contains($champ, $mot) ? 40 : 0;
    }

    /** Minuscules sans accent ni apostrophe : « Foy’s » et « foys » se valent. */
    private function simplifier(string $texte): string
    {
        return str_replace(["'", '’'], '', Str::lower(Str::ascii($texte)));
    }
}
