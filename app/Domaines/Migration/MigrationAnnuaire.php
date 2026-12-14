<?php

namespace App\Domaines\Migration;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Annuaire\Telephone;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Niveau;
use App\Domaines\Droits\Role;
use App\Domaines\Historique\Historique;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

/**
 * Reprise de l'annuaire de l'ancien MyTBK (page « Boquettes »), une seule fois.
 *
 * Les choix sont dans docs/decisions.md (« Annuaire = rôles + personnes ») :
 * - une boquette devient un **rôle sans droit** (le rôle existe déjà ? on le réutilise) ;
 * - le boul'ss d'une personne devient son **niveau** dans ce rôle ;
 * - la personne est retrouvée parmi les PG déjà repris de l'ancien Buqueur
 *   par **buque + fam's** (sans majuscules ni apostrophes) ; une personne
 *   introuvable ou ambiguë n'est pas reprise (comptée dans le rapport, jamais
 *   nommée : on ne crée pas de compte à partir d'un annuaire) ;
 * - le téléphone, le prénom et le nom ne servent qu'à **compléter** un PG
 *   qui n'a pas encore ces champs (le CSV de complément passe avant).
 *
 * Source : le fichier `pages/boquettes/boquettes-data.php` de l'ancien site
 * (on en lit le JSON sans l'exécuter), ou ce même JSON seul.
 * Ce sont de vraies données : le fichier ne doit jamais entrer dans le dépôt.
 */
class MigrationAnnuaire
{
    /**
     * Du plus haut au plus bas. Les autres boul'ss viennent après, dans
     * l'ordre où on les rencontre ; chacun reste modifiable ensuite par le
     * chef² du rôle.
     */
    public const GRADES_PAR_HIERARCHIE = ['chef²', 'chef2', 'zident', 'vice-zident', 'trésorier', 'secrétaire'];

    public function __construct(private Telephone $telephone) {}

    /**
     * @return list<array{nom: string, description: string, membres: list<array{buque: string, fams: string, nom: string, bouls: string, telephone: string}>}>
     */
    public function lire(string $contenu): array
    {
        if (preg_match('/<<<[\'"]?JSON[\'"]?\R(.*?)\R\s*JSON;/s', $contenu, $morceau)) {
            $contenu = $morceau[1];
        }

        $donnees = json_decode($contenu, true);
        if (! is_array($donnees)) {
            throw new RuntimeException('Le fichier de l’annuaire de l’ancien MyTBK n’est pas lisible (JSON attendu, seul ou dans boquettes-data.php).');
        }

        $boquettes = [];
        foreach ($donnees as $i => $boquette) {
            $nom = trim((string) ($boquette['nom'] ?? ''));
            if ($nom === '' || ! is_array($boquette['membres'] ?? null)) {
                throw new RuntimeException('Annuaire : la boquette n° '.($i + 1).' n’a pas de nom ou pas de liste de membres.');
            }

            $boquettes[] = [
                'nom' => mb_substr($nom, 0, 100),
                'description' => trim((string) ($boquette['description'] ?? '')),
                'membres' => array_map(fn (array $m) => [
                    'buque' => trim((string) ($m['buque'] ?? '')),
                    'fams' => trim((string) ($m['fams'] ?? '')),
                    'nom' => trim((string) ($m['nom'] ?? '')),
                    'bouls' => trim((string) ($m['bouls'] ?? '')),
                    'telephone' => trim((string) ($m['telephone'] ?? '')),
                ], array_values(array_filter($boquette['membres'], 'is_array'))),
            ];
        }

        return $boquettes;
    }

    /**
     * À appeler après la reprise des PG, dans la même transaction.
     *
     * @param  list<array{nom: string, description: string, membres: list<array<string, string>>}>  $boquettes
     */
    public function reprendre(array $boquettes, RapportMigration $rapport, ?int $auteurPgId): void
    {
        $pgParIdentite = $this->indexerLesPg();
        $ordreDesGrades = $this->ordreDesGrades($boquettes);
        $dejaCompletes = [];

        foreach ($boquettes as $boquette) {
            $role = Role::where('nom', $boquette['nom'])->first();
            $nouveau = $role === null;

            if ($nouveau) {
                $role = Role::create([
                    'nom' => $boquette['nom'],
                    'slug' => $this->slugLibre($boquette['nom']),
                    'description' => $this->descriptionUtile($boquette['description']),
                    'permissions_autorisees' => [],
                    'gestion_deleguee' => false,
                ]);
                $rapport->rolesCrees++;
            } else {
                $rapport->rolesExistants++;
            }

            $niveaux = $this->niveauxDuRole($role, $boquette['membres'], $ordreDesGrades, $nouveau, $rapport);
            $ajoutes = 0;

            foreach ($boquette['membres'] as $membre) {
                $trouves = $pgParIdentite[$this->cleIdentite($membre['buque'], $membre['fams'])] ?? [];

                if (count($trouves) === 0) {
                    $rapport->annuaireSansPg++;

                    continue;
                }
                if (count($trouves) > 1) {
                    $rapport->annuaireAmbigus++;

                    continue;
                }

                $pg = $trouves[0];
                $niveau = $niveaux[mb_strtolower($this->nomDuGrade($membre['bouls']))];

                if (MembreRole::where('role_id', $role->id)->where('pg_id', $pg->id)->exists()) {
                    $rapport->annuaireDejaMembres++;
                } else {
                    MembreRole::create(['role_id' => $role->id, 'pg_id' => $pg->id, 'niveau_id' => $niveau->id]);
                    $rapport->membresAjoutes++;
                    $ajoutes++;
                }

                if (! isset($dejaCompletes[$pg->id])) {
                    $dejaCompletes[$pg->id] = true;
                    $this->completerLePg($pg, $membre, $rapport, $auteurPgId);
                }
            }

            Historique::noter('role.migre_annuaire', $role, ['nouveau' => $nouveau, 'membres_ajoutes' => $ajoutes], $auteurPgId);
        }
    }

    /** @return array<string, list<Pg>> */
    private function indexerLesPg(): array
    {
        $index = [];
        foreach (Pg::whereNotNull('ancien_id')->get() as $pg) {
            $index[$this->cleIdentite((string) $pg->buque, (string) $pg->fams)][] = $pg;
        }

        return $index;
    }

    /** Sans majuscules, sans espaces ni apostrophes : « Fam’s 12 » = « fams12 ». */
    private function cleIdentite(string $buque, string $fams): string
    {
        $net = fn (string $texte) => preg_replace('/[\s\'’`\-]+/u', '', mb_strtolower(trim($texte)));

        // La fam's garde son tiret (« 96-153 ») : c'est une identité, pas un mot.
        return $net($buque).'|'.preg_replace('/\s+/u', '', mb_strtolower(trim($fams)));
    }

    /**
     * Tous les boul'ss rencontrés, du plus haut grade au plus bas.
     *
     * @param  list<array{membres: list<array<string, string>>}>  $boquettes
     * @return array<string, int> nom du grade (minuscules) => rang global
     */
    private function ordreDesGrades(array $boquettes): array
    {
        $vus = [];
        foreach ($boquettes as $boquette) {
            foreach ($boquette['membres'] as $membre) {
                $vus[mb_strtolower($this->nomDuGrade($membre['bouls']))] ??= count($vus);
            }
        }

        uksort($vus, function (string $a, string $b) use ($vus) {
            $rangA = array_search($a, self::GRADES_PAR_HIERARCHIE, true);
            $rangB = array_search($b, self::GRADES_PAR_HIERARCHIE, true);

            return [$rangA === false ? 1000 : $rangA, $vus[$a]] <=> [$rangB === false ? 1000 : $rangB, $vus[$b]];
        });

        return array_flip(array_keys($vus));
    }

    private function nomDuGrade(string $bouls): string
    {
        return mb_substr(trim($bouls) ?: 'Membre', 0, 60);
    }

    /**
     * Les niveaux du rôle pour ces membres (créés au besoin, du plus haut
     * grade au plus bas). Un rôle neuf garde un niveau chef² : son premier.
     *
     * @param  list<array<string, string>>  $membres
     * @param  array<string, int>  $ordre
     * @return array<string, Niveau> indexés par nom de grade en minuscules
     */
    private function niveauxDuRole(Role $role, array $membres, array $ordre, bool $nouveau, RapportMigration $rapport): array
    {
        $niveaux = [];
        foreach ($role->niveaux()->get() as $niveau) {
            $niveaux[mb_strtolower($niveau->nom)] = $niveau;
        }

        $demandes = [];
        foreach ($membres as $membre) {
            $grade = $this->nomDuGrade($membre['bouls']);
            $demandes[mb_strtolower($grade)] = $grade;
        }
        uksort($demandes, fn (string $a, string $b) => ($ordre[$a] ?? 0) <=> ($ordre[$b] ?? 0));

        $rang = (int) $role->niveaux()->max('rang');
        $premier = ! $role->niveaux()->exists();
        foreach ($demandes as $cle => $grade) {
            if (isset($niveaux[$cle])) {
                continue;
            }
            $niveaux[$cle] = $role->niveaux()->create([
                'nom' => $grade,
                'rang' => ++$rang,
                'est_chef' => $premier,
                'permissions' => [],
            ]);
            $premier = false;
            $rapport->niveauxCrees++;
        }

        return $niveaux;
    }

    /** Retire la phrase générée par l'ancien site (« Cette fiche regroupe N contacts… »). */
    private function descriptionUtile(string $description): ?string
    {
        if ($description === '' || preg_match('/^Cette fiche regroupe [0-9]+ contacts renseignés pour la boquette .+\.$/u', $description)) {
            return null;
        }

        return mb_substr($description, 0, 2000);
    }

    /**
     * @param  array<string, string>  $membre
     */
    private function completerLePg(Pg $pg, array $membre, RapportMigration $rapport, ?int $auteurPgId): void
    {
        $champs = [];

        if (blank($pg->telephone) && $membre['telephone'] !== '') {
            try {
                if ($numero = $this->telephone->normaliser($membre['telephone'])) {
                    $champs['telephone'] = $numero;
                    $rapport->telephonesRepris++;
                }
            } catch (InvalidArgumentException) {
                $rapport->telephonesInvalides++;
            }
        }

        if (blank($pg->prenom) && blank($pg->nom) && ($identite = $this->separerPrenomEtNom($membre['nom']))) {
            $champs += $identite;
            $rapport->nomsCompletes++;
        }

        if ($champs !== []) {
            $pg->forceFill($champs)->save();
            Historique::noter('compte.complete_annuaire', $pg, ['champs' => array_keys($champs)], $auteurPgId);
        }
    }

    /**
     * « Marie-Claire DUPONT MARTIN » : le nom, ce sont les mots tout en
     * majuscules ; le prénom, ce qui reste. Si on ne sait pas, on ne devine pas.
     *
     * @return ?array{prenom: string, nom: string}
     */
    private function separerPrenomEtNom(string $complet): ?array
    {
        $prenom = [];
        $nom = [];
        foreach (preg_split('/\s+/u', trim($complet), -1, PREG_SPLIT_NO_EMPTY) as $mot) {
            $estMajuscule = preg_match('/\p{Lu}{2}/u', $mot) && $mot === mb_strtoupper($mot);
            $estMajuscule ? $nom[] = $mot : $prenom[] = $mot;
        }

        if ($prenom === [] || $nom === []) {
            return null;
        }

        return ['prenom' => implode(' ', $prenom), 'nom' => implode(' ', $nom)];
    }

    private function slugLibre(string $nom): string
    {
        $base = Str::slug($nom) ?: 'role';
        $slug = $base;
        $i = 2;
        while (Role::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
