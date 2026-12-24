<?php

namespace App\Domaines\Reglages;

use Illuminate\Support\Facades\DB;

/**
 * La table `reglages`, lue UNE fois par requête web (ou par tâche de la file,
 * ou par commande artisan) au lieu d'une requête à chaque Reglages::valeur.
 * Rien n'est gardé d'une requête à l'autre : un réglage changé vaut dès la
 * suivante. Reglages::definir appelle oublier().
 */
class ReglagesEnMemoire
{
    /** @var ?array<string, string> clé → valeur stockée (JSON) ; null = pas encore lue */
    private ?array $stockees = null;

    public function stockee(string $cle): ?string
    {
        $this->stockees ??= DB::table('reglages')->pluck('valeur', 'cle')->all();

        return $this->stockees[$cle] ?? null;
    }

    public function oublier(): void
    {
        $this->stockees = null;
    }
}
