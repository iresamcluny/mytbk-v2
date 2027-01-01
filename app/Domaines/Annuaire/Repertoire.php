<?php

namespace App\Domaines\Annuaire;

use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Role;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * L'annuaire : qui est dans quel rôle, et qui est cette personne.
 *
 * Un rôle sans aucun droit (une ancienne « boquette ») y apparaît comme les
 * autres : le grade du PG dans le rôle est son niveau (chef², boul'ss…).
 * Un rôle caché (`roles.dans_annuaire`) n'y figure nulle part : ni dans la liste,
 * ni dans la recherche, ni sous le nom de ses membres.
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
     * Les rôles affichés, par nom, avec leur nombre de membres (liste affichée sans recherche).
     * Seuls les rôles dépliés ont leurs membres, triés : avec des milliers de PG,
     * envoyer tout le monde faisait une page de plusieurs mégaoctets.
     *
     * @param  list<int>  $deplies  numéros des rôles dépliés
     * @return Collection<int, Role>
     */
    public function roles(string $tri = self::PAR_GRADE, array $deplies = []): Collection
    {
        $roles = Role::query()
            ->dansAnnuaire()
            ->withCount(['membres' => fn ($q) => $q->whereHas('pg', fn ($q) => $q->whereNull('anonymise_le'))])
            ->orderBy('nom')->get();
        $this->chargerLesMembres($roles->whereIn('id', $deplies), $tri);

        return $roles;
    }

    /** @param  EloquentCollection<int, Role>  $roles */
    private function chargerLesMembres(EloquentCollection $roles, string $tri): void
    {
        $roles->load('membres.pg', 'membres.niveau')->each(fn (Role $role) => $this->trierLesMembres($role, $tri));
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

        // Peu de rôles : on les compare en PHP (sans accent ni apostrophe, « foys » trouve « Foy’s »).
        $roles = Role::query()
            ->dansAnnuaire()
            ->get()
            ->map(fn (Role $role) => ['type' => 'role', 'objet' => $role, 'score' => $this->scoreMini($mots, [[$role->nom, 1.0]])])
            ->filter(fn (array $r) => $r['score'] > 0);

        $personnes = Pg::query()
            ->whereNull('anonymise_le')
            // Recherche commune du site (« 35 » : la fam's 35 seulement), sans le mail.
            ->recherche($texte, avecEmail: false)
            ->with(['appartenances' => fn ($q) => $q->whereHas('role', fn ($q) => $q->dansAnnuaire())->with('role', 'niveau')])
            ->limit(200)
            ->get()
            ->map(fn (Pg $pg) => [
                'type' => 'personne',
                'objet' => $pg,
                'score' => $this->scoreMini($mots, [[$pg->fams, 1.0], [$pg->buque, 1.0], [$pg->nom, 1.0], [$pg->prenom, 1.0], [$pg->promo, 0.6], [$pg->tbk.$pg->promo, 0.6]]),
            ]);

        // Pour un numéro, les personnes suivent l'ordre commun (Cluny, prom's) ; les rôles restent devant.
        // Pour un texte, Cluny d'abord, puis la pertinence (un rôle compte comme Cluny).
        $numero = RecherchePg::estUneFams($texte);
        $rang = fn (array $r) => $r['objet'] instanceof Pg
            ? ($numero ? 1 : RecherchePg::rangTbk($r['objet']))
            : 0;
        $parPertinence = fn (array $a, array $b) => ($rang($a) <=> $rang($b))
            ?: ($numero && $a['objet'] instanceof Pg && $b['objet'] instanceof Pg
                ? $this->comparerPromo($a['objet'], $b['objet'])
                : (($b['score'] <=> $a['score'])
                    ?: (($a['type'] === 'role' ? 0 : 1) <=> ($b['type'] === 'role' ? 0 : 1))
                    ?: ($a['objet'] instanceof Pg && $b['objet'] instanceof Pg
                        ? $this->comparerPromo($a['objet'], $b['objet'])
                        : strcmp($this->nomDe($a['objet']), $this->nomDe($b['objet'])))));

        if ($tri === self::PERTINENCE) {
            return $this->garder($roles->concat($personnes)->sort($parPertinence), $tri);
        }

        $personnes = $personnes->sort(fn (array $a, array $b) => $tri === self::PAR_PROMO
            ? ($this->comparerPromo($a['objet'], $b['objet']))
            : ($this->meilleurGrade($a['objet']) <=> $this->meilleurGrade($b['objet']) ?: $this->comparerPromo($a['objet'], $b['objet'])));

        return $this->garder($roles->sort($parPertinence)->concat($personnes), $tri);
    }

    /** Les premiers résultats ; les membres ne sont lus que pour les rôles gardés. */
    private function garder(Collection $resultats, string $tri): Collection
    {
        $gardes = $resultats->take(self::MAX_RESULTATS)->values();
        $this->chargerLesMembres(new EloquentCollection($gardes->where('type', 'role')->pluck('objet')->all()), $tri);

        return $gardes;
    }

    /**
     * Les membres d'un rôle (déjà triés) rangés en groupes qui se suivent, pour se repérer
     * dans un rôle déplié : un groupe par grade, ou un groupe par prom's si on trie par prom's
     * (les prom's de Cluny d'abord, puis celles des autres tabagn's).
     *
     * @return Collection<int, array{titre: string, chef: bool, par_grade: bool, membres: Collection<int, MembreRole>}>
     */
    public function groupes(Role $role, string $tri = self::PAR_GRADE): Collection
    {
        $parGrade = $tri !== self::PAR_PROMO;

        return $role->membres
            ->groupBy(fn (MembreRole $m) => $parGrade ? 'grade-'.$m->niveau_id : 'promo-'.RecherchePg::rangTbk($m->pg).'-'.$m->pg->promo)
            ->map(fn (Collection $membres) => [
                'titre' => $parGrade
                    ? $membres->first()->niveau->nom
                    : 'Prom’s '.$membres->first()->pg->promo.(RecherchePg::rangTbk($membres->first()->pg) ? ', autres tabagn’s' : ''),
                'chef' => $parGrade && (bool) $membres->first()->niveau->est_chef,
                'par_grade' => $parGrade,
                'membres' => $membres->values(),
            ])
            ->values();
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

    /** Cluny d'abord, prom's la plus récente d'abord, puis fam's, puis nom. */
    private function comparerPromo(Pg $a, Pg $b): int
    {
        return RecherchePg::comparer($a, $b)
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
