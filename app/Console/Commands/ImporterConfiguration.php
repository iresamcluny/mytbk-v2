<?php

namespace App\Console\Commands;

use App\Domaines\Migration\ConfigurationDuSite;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Reprend sur ce site la configuration d'un autre. Essai à blanc par défaut.
 */
class ImporterConfiguration extends Command
{
    protected $signature = 'mytbk:importer-configuration {fichier : Fichier écrit par mytbk:exporter-configuration}
        {--confirmer : Enregistrer pour de vrai (sans cette option : essai à blanc)}';

    protected $description = 'Importe la configuration exportée d\'un autre site, après la reprise de l\'ancien Buqueur';

    public function handle(ConfigurationDuSite $configuration): int
    {
        $fichier = $this->argument('fichier');
        if (! is_readable($fichier)) {
            $this->error("Fichier introuvable : $fichier");

            return self::FAILURE;
        }
        $essai = ! $this->option('confirmer');
        $this->info($essai ? 'Essai à blanc : rien ne sera enregistré.' : 'Import réel.');

        try {
            $rapport = $configuration->importer(json_decode(file_get_contents($fichier), true) ?? [], $essai);
        } catch (RuntimeException $erreur) {
            $this->error($erreur->getMessage().' Rien n’a été enregistré.');

            return self::FAILURE;
        }

        $this->table(['Quoi', 'Créées', 'Mises à jour'], collect($rapport['creees'])
            ->map(fn (int $n, string $table) => [$table, $n, $rapport['mises_a_jour'][$table]])->values()->all());
        $this->line("Réglages : {$rapport['reglages']}. Membres de rôle : {$rapport['membres']}, sans compte repris (ignorés) : {$rapport['membres_sans_compte']}.");
        if ($rapport['a_ressaisir'] !== []) {
            $this->warn('À ressaisir dans Réglages : '.implode(', ', $rapport['a_ressaisir']));
        }
        $this->info($essai ? 'Essai réussi. Relance avec --confirmer pour enregistrer.' : 'Configuration enregistrée.');

        return self::SUCCESS;
    }
}
