<?php

namespace App\Console\Commands;

use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\Montant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Règle vérifiée en continu (§ 3.6 et § 11) : pour chaque entité, le solde en
 * cache de chaque PG est égal à la somme de ses mouvements.
 * Code de sortie 1 s'il y a un écart (pour l'alerte).
 */
class VerifierSoldes extends Command
{
    protected $signature = 'mytbk:verifier-soldes';

    protected $description = 'Vérifie que chaque solde est égal à la somme des mouvements, pour chaque entité';

    public function handle(Journal $journal): int
    {
        $resultat = self::SUCCESS;

        foreach (Entite::cases() as $entite) {
            $ecarts = $journal->ecarts($entite);

            if ($ecarts === []) {
                $this->info("{$entite->libelle()} : aucun écart.");

                continue;
            }

            $resultat = self::FAILURE;
            $this->error("{$entite->libelle()} : ".count($ecarts).' écart(s) !');
            foreach ($ecarts as $e) {
                $this->line(sprintf('  PG %d : en cache %s, recalculé %s', $e['pg_id'], Montant::formater($e['en_cache']), Montant::formater($e['recalcule'])));
            }
            // Pas de montant ni de nom dans les journaux du serveur pour le
            // compte 2 (§ 3.7) : seulement le nombre d'écarts.
            Log::critical("Écart entre soldes et mouvements ({$entite->libelle()})", ['nombre' => count($ecarts)]);
        }

        return $resultat;
    }
}
