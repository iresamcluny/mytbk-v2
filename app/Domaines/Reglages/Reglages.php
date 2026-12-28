<?php

namespace App\Domaines\Reglages;

use App\Domaines\Argent\Montant;
use App\Domaines\Historique\Historique;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Réglages métier modifiables sans toucher au code (§ 6).
 *
 * - La liste des réglages, leur explication, leur valeur par défaut et leurs
 *   bornes sont dans config/mytbk.php (section « reglages »).
 * - Une valeur changée depuis l'admin est stockée dans la table `reglages`,
 *   et chaque changement est gardé dans `historique_reglages`.
 * - Un réglage « chiffre » (clé d'API, secret HelloAsso…) est stocké chiffré
 *   avec la clé de l'application (APP_KEY) : une copie de la base ne le
 *   révèle pas. Il n'est jamais renvoyé à l'écran (voir estEnEcritureSeule).
 */
class Reglages
{
    /** Titres des thèmes de l'écran admin : préfixe de la clé (avant le point) → titre. */
    public const GROUPES = [
        'modules' => 'Modules du site',
        'argent' => 'Argent',
        'rechargement' => 'Rechargement des comptes',
        'helloasso' => 'HelloAsso (paiement en ligne)',
        'caisse' => 'Caisse',
        'pin' => 'PIN serveur',
        'mode_service' => 'Mode service',
        'consos' => 'Consos',
        'commandes' => 'Commandes (service burger)',
        'stock' => 'Stock',
        'harpags' => 'Harpag’s',
        'justificatifs' => 'Justificatifs',
        'carte_bleue' => 'Carte bleue',
        'contestations' => 'Contestations',
        'sans_alcool' => 'Sans alcool',
        'alcoolemie' => 'Alcoolémie',
        'annuaire' => 'Annuaire et recherche',
        'exances' => 'Exances',
        'rgpd' => 'RGPD',
        'tuysse' => 'Tuysse',
        'qveur' => 'Qveur, Cloud et Films',
        'micromarche' => 'Micromarché',
        'boutique' => 'E-boutique du C-vis',
        'amphis' => 'Amphis',
        'sondages' => 'Sondages',
        'annonces' => 'Annonces',
        'propositions' => 'Propositions d’amélioration',
        'biaude' => 'Biaude en 3D',
        'usage' => 'Mesure d’usage (anonyme)',
    ];

    /**
     * Les familles de l'écran admin : titre → préfixes de clé (voir GROUPES), dans
     * l'ordre d'affichage. Un nouveau préfixe se range ici ET dans GROUPES ; sinon
     * il tombe dans « Autres réglages » (un test le signale).
     */
    public const FAMILLES = [
        'Modules du site' => ['modules'],
        'Caisse et argent' => ['argent', 'rechargement', 'helloasso', 'caisse', 'pin', 'mode_service', 'consos', 'commandes', 'micromarche', 'boutique'],
        'Stock et compta' => ['stock', 'harpags', 'justificatifs', 'carte_bleue', 'contestations'],
        'Vie de l’école' => ['annuaire', 'exances', 'amphis', 'sondages', 'annonces', 'biaude', 'propositions'],
        'Prévention' => ['sans_alcool', 'alcoolemie'],
        'Données personnelles' => ['rgpd', 'usage'],
        'Liens du site' => ['tuysse', 'qveur'],
    ];

    public const AUTRES = 'Autres réglages';

    /**
     * Tous les réglages rangés pour l'écran : famille → thème (GROUPES) → clé → définition.
     * Les familles vides n'apparaissent pas.
     *
     * @return array<string, array<string, array<string, array<string, mixed>>>>
     */
    public static function parFamilles(): array
    {
        $rangement = [];
        foreach (self::FAMILLES as $famille => $prefixes) {
            foreach ($prefixes as $prefixe) {
                $rangement[$prefixe] = $famille;
            }
        }

        $resultat = array_fill_keys([...array_keys(self::FAMILLES), self::AUTRES], []);

        // On suit l'ordre des préfixes dans FAMILLES, puis celui du fichier de config.
        $prefixesEnOrdre = array_merge(...array_values(self::FAMILLES));
        $reglages = config('mytbk.reglages');
        $parPrefixe = [];
        foreach ($reglages as $cle => $definition) {
            $parPrefixe[explode('.', $cle)[0]][$cle] = $definition;
        }
        $rang = array_flip($prefixesEnOrdre);
        uksort($parPrefixe, fn ($a, $b) => ($rang[$a] ?? PHP_INT_MAX) <=> ($rang[$b] ?? PHP_INT_MAX));

        foreach ($parPrefixe as $prefixe => $liste) {
            $resultat[$rangement[$prefixe] ?? self::AUTRES][self::titreDuGroupe($prefixe.'.x')] = $liste;
        }

        return array_filter($resultat);
    }

    /**
     * L'explication d'un réglage telle qu'on la lit à l'écran. Les montants se
     * tapent en euros alors que config/mytbk.php parle encore de centimes
     * (« en centimes », « Exemple : 5000 = 50,00 € ») : on traduit ici.
     */
    public static function explication(string $cle): string
    {
        $definition = self::definition($cle);
        $texte = $definition['explication'];

        if ($definition['type'] !== 'centimes') {
            return $texte;
        }

        $texte = str_replace(', en centimes', '', $texte);

        return (string) preg_replace_callback('/Exemple : (\d+) = (\d)?/u', fn ($m) => 'Exemple : '.(isset($m[2]) ? $m[2] : Montant::formater((int) $m[1]).' : '), $texte);
    }

    /** Un réglage en euros à l'écran (« 50,00 ») ; les autres tels quels. */
    public static function saisie(string $cle, mixed $valeur): string
    {
        if ($valeur === null) {
            return '';
        }

        return (self::definition($cle)['type'] === 'centimes' && is_int($valeur))
            ? number_format($valeur / 100, 2, ',', '')
            : (string) $valeur;
    }

    public static function titreDuGroupe(string $cle): string
    {
        $prefixe = explode('.', $cle)[0];

        return self::GROUPES[$prefixe] ?? ucfirst(str_replace('_', ' ', $prefixe));
    }

    public static function valeur(string $cle): mixed
    {
        $definition = self::definition($cle);

        $stockee = app(ReglagesEnMemoire::class)->stockee($cle);

        if ($stockee === null) {
            return $definition['defaut'];
        }

        $valeur = json_decode($stockee, true);
        if (($definition['chiffre'] ?? false) && is_string($valeur)) {
            try {
                return Crypt::decryptString($valeur);
            } catch (DecryptException) {
                // APP_KEY changée : le secret est perdu, il faut le ressaisir.
                return null;
            }
        }

        return $valeur;
    }

    /**
     * Un réglage qu'on peut remplacer mais jamais relire à l'écran (secret
     * chiffré) : le champ reste vide, l'historique ne montre que « *** ».
     */
    public static function estEnEcritureSeule(string $cle): bool
    {
        return (bool) (self::definition($cle)['chiffre'] ?? false);
    }

    /**
     * Vérifie qu'une valeur respecte la définition du réglage (type, bornes,
     * longueur) ; lève InvalidArgumentException avec un message lisible sinon.
     * Appelé par definir, et par l'écran avant de demander une confirmation.
     */
    public static function verifier(string $cle, mixed $valeur): void
    {
        $definition = self::definition($cle);

        if (in_array($definition['type'], ['entier', 'centimes'], true)) {
            if (! is_int($valeur)) {
                throw new InvalidArgumentException("Le réglage $cle attend un nombre entier.");
            }
            if ($valeur < $definition['min'] || $valeur > $definition['max']) {
                throw new InvalidArgumentException("Le réglage $cle doit être entre {$definition['min']} et {$definition['max']}.");
            }
        }

        if ($definition['type'] === 'date' && $valeur !== null) {
            $date = is_string($valeur) ? \DateTime::createFromFormat('!Y-m-d', $valeur) : false;
            if (! $date || $date->format('Y-m-d') !== $valeur) {
                throw new InvalidArgumentException("Le réglage $cle attend une date au format AAAA-MM-JJ.");
            }
        }

        if ($definition['type'] === 'texte' && ! ($valeur === null && ($definition['facultatif'] ?? false))) {
            $longueurMax = $definition['longueur_max'] ?? 50;
            if (! is_string($valeur) || $valeur === '' || mb_strlen($valeur) > $longueurMax) {
                throw new InvalidArgumentException("Le réglage $cle attend un texte de 1 à $longueurMax caractères.");
            }
        }
    }

    /**
     * Change un réglage, en respectant ses bornes, et garde l'historique.
     */
    public static function definir(string $cle, mixed $valeur, ?int $auteurPgId): void
    {
        $definition = self::definition($cle);
        self::verifier($cle, $valeur);

        $ancienne = self::valeur($cle);
        // Un mot de passe partagé ne se garde jamais en clair dans les historiques.
        $secret = $definition['secret'] ?? false;
        $ancienneNotee = $secret && $ancienne !== null ? '***' : $ancienne;
        $nouvelleNotee = $secret && $valeur !== null ? '***' : $valeur;

        $stockee = ($definition['chiffre'] ?? false) && is_string($valeur) ? Crypt::encryptString($valeur) : $valeur;

        DB::transaction(function () use ($cle, $stockee, $ancienneNotee, $nouvelleNotee, $auteurPgId) {
            DB::table('reglages')->updateOrInsert(
                ['cle' => $cle],
                ['valeur' => json_encode($stockee), 'modifie_par_pg_id' => $auteurPgId, 'updated_at' => now(), 'created_at' => now()],
            );
            DB::table('historique_reglages')->insert([
                'cle' => $cle,
                'ancienne_valeur' => json_encode($ancienneNotee),
                'nouvelle_valeur' => json_encode($nouvelleNotee),
                'auteur_pg_id' => $auteurPgId,
                'created_at' => now(),
            ]);
        });

        app(ReglagesEnMemoire::class)->oublier();
        Historique::noter('reglage.modifie', null, ['cle' => $cle, 'ancienne' => $ancienneNotee, 'nouvelle' => $nouvelleNotee], $auteurPgId);
    }

    /** @return array{explication: string, defaut: mixed, min?: int, max?: int, type: string, sensible: bool, facultatif?: bool, longueur_max?: int, secret?: bool} */
    public static function definition(string $cle): array
    {
        // Les clés contiennent des points : on ne passe pas par config("a.b.c").
        $definition = config('mytbk.reglages')[$cle] ?? null;

        if (! is_array($definition)) {
            throw new InvalidArgumentException("Réglage inconnu : $cle (à déclarer dans config/mytbk.php).");
        }

        return $definition;
    }
}
