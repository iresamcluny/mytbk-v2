<?php

namespace App\Domaines\Reglages;

use App\Domaines\Historique\Historique;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Réglages métier modifiables sans toucher au code (§ 6).
 *
 * - La liste des réglages, leur explication, leur valeur par défaut et leurs
 *   bornes sont dans config/mytbk.php (section « reglages »).
 * - Une valeur changée depuis l'admin est stockée dans la table `reglages`,
 *   et chaque changement est gardé dans `historique_reglages`.
 */
class Reglages
{
    /** Titres des thèmes de l'écran admin : préfixe de la clé (avant le point) → titre. */
    public const GROUPES = [
        'argent' => 'Argent',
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
        'exances' => 'Exances',
        'rgpd' => 'RGPD',
        'tuysse' => 'Tuysse',
        'qveur' => 'Qveur, Cloud et Films',
        'micromarche' => 'Micromarché',
        'amphis' => 'Amphis',
        'sondages' => 'Sondages',
    ];

    public static function titreDuGroupe(string $cle): string
    {
        $prefixe = explode('.', $cle)[0];

        return self::GROUPES[$prefixe] ?? ucfirst(str_replace('_', ' ', $prefixe));
    }

    public static function valeur(string $cle): mixed
    {
        $definition = self::definition($cle);

        $stockee = Cache::remember("reglage.$cle", 60, fn () => DB::table('reglages')->where('cle', $cle)->value('valeur'));

        return $stockee === null ? $definition['defaut'] : json_decode($stockee, true);
    }

    /**
     * Change un réglage, en respectant ses bornes, et garde l'historique.
     */
    public static function definir(string $cle, mixed $valeur, ?int $auteurPgId): void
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

        $ancienne = self::valeur($cle);
        // Un mot de passe partagé ne se garde jamais en clair dans les historiques.
        $secret = $definition['secret'] ?? false;
        $ancienneNotee = $secret && $ancienne !== null ? '***' : $ancienne;
        $nouvelleNotee = $secret && $valeur !== null ? '***' : $valeur;

        DB::transaction(function () use ($cle, $valeur, $ancienneNotee, $nouvelleNotee, $auteurPgId) {
            DB::table('reglages')->updateOrInsert(
                ['cle' => $cle],
                ['valeur' => json_encode($valeur), 'modifie_par_pg_id' => $auteurPgId, 'updated_at' => now(), 'created_at' => now()],
            );
            DB::table('historique_reglages')->insert([
                'cle' => $cle,
                'ancienne_valeur' => json_encode($ancienneNotee),
                'nouvelle_valeur' => json_encode($nouvelleNotee),
                'auteur_pg_id' => $auteurPgId,
                'created_at' => now(),
            ]);
        });

        Cache::forget("reglage.$cle");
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
