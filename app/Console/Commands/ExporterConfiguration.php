<?php

namespace App\Console\Commands;

use App\Domaines\Migration\ConfigurationDuSite;
use Illuminate\Console\Command;

/**
 * Écrit la configuration du site (consos, prix, rôles, réglages…) dans un
 * fichier, à reprendre ailleurs avec mytbk:importer-configuration.
 */
class ExporterConfiguration extends Command
{
    protected $signature = 'mytbk:exporter-configuration {fichier : Fichier JSON à créer}';

    protected $description = 'Exporte la configuration du site (sans compte, solde ni buquage)';

    public function handle(ConfigurationDuSite $configuration): int
    {
        $fichier = $this->argument('fichier');
        $donnees = $configuration->exporter();

        // Le fichier contient les mots de passe partagés (Tuysse, Qveur) : lisible par son seul auteur.
        $ancien = umask(0077);
        $ecrit = file_put_contents($fichier, json_encode($donnees, JSON_THROW_ON_ERROR));
        umask($ancien);

        if ($ecrit === false) {
            $this->error("Impossible d’écrire $fichier.");

            return self::FAILURE;
        }

        $this->table(['Quoi', 'Nombre'], [
            ...collect($donnees['tables'])->map(fn (array $l, string $t) => [$t, count($l)])->values()->all(),
            ['membres de rôle', count($donnees['membres'])],
            ['réglages', count($donnees['reglages'])],
            ['images', count($donnees['fichiers'])],
        ]);

        return self::SUCCESS;
    }
}
