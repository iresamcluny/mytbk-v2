<?php

namespace App\Console\Commands;

use App\Domaines\Annuaire\ReunionTabagns;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Réunit deux tabagn's qui sont le même campus. Par défaut, ne fait que
 * montrer ce qui changerait. Mode d'emploi : docs/guides/reunir-deux-tabagns.md.
 */
class ReunirTabagns extends Command
{
    protected $signature = 'mytbk:reunir-tabagns
        {ancien : Tabagn’s qui disparaît, par exemple KIN}
        {nouveau : Tabagn’s qui reste, par exemple Ai}
        {--confirmer : Enregistrer pour de vrai (sans cette option : essai à blanc)}
        {--malgre-les-conflits : Réunir même si des PG ont la même fam’s et la même prom’s}
        {--separer : Retour en arrière : rendre leur ancien tabagn’s aux PG déplacés}';

    protected $description = 'Réunit deux tabagn’s qui sont le même campus (essai à blanc par défaut)';

    public function handle(ReunionTabagns $reunion): int
    {
        $ancien = trim($this->argument('ancien'));
        $nouveau = trim($this->argument('nouveau'));

        try {
            if ($this->option('separer')) {
                if (! $this->option('confirmer')) {
                    $this->info('Essai à blanc : ajoute --confirmer pour revenir en arrière.');

                    return self::SUCCESS;
                }
                $this->info($reunion->separer($ancien, $nouveau)." PG remis dans leur ancien tabagn’s ($ancien).");

                return self::SUCCESS;
            }

            $this->info($reunion->membres($ancien)->count()." PG $ancien, ".$reunion->membres($nouveau)->count()." PG $nouveau.");

            $conflits = $reunion->conflits($ancien, $nouveau);
            if ($conflits !== []) {
                $this->warn(count($conflits).' conflit(s) : même fam’s et même prom’s des deux côtés.');
                $this->table(["PG $ancien", "PG $nouveau", 'Même buque'], array_map(fn (array $c) => [
                    "n° {$c['ancien']->id} {$c['ancien']->nomAffiche()}",
                    "n° {$c['nouveau']->id} {$c['nouveau']->nomAffiche()}",
                    $c['meme_buque'] ? 'oui, sans doute un double compte' : 'non',
                ], $conflits));
            }

            if (! $this->option('confirmer')) {
                $this->info('Essai à blanc : rien n’est enregistré. Relance avec --confirmer.');

                return self::SUCCESS;
            }

            $this->info($reunion->reunir($ancien, $nouveau, (bool) $this->option('malgre-les-conflits'))." PG passés de $ancien à $nouveau.");
        } catch (RuntimeException $erreur) {
            $this->error($erreur->getMessage().' Rien n’a été enregistré.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
