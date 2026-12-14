<?php

namespace App\Console\Commands;

use App\Domaines\Rechargement\RechargementsEnLigne;
use Illuminate\Console\Command;

class VerifierPaiementsHelloAsso extends Command
{
    protected $signature = 'mytbk:verifier-paiements-helloasso';

    protected $description = 'Relit chez HelloAsso les rechargements en ligne en attente, crédite ceux qui sont payés et abandonne les trop vieux';

    public function handle(RechargementsEnLigne $rechargements): int
    {
        ['credites' => $credites, 'abandonnes' => $abandonnes] = $rechargements->rattraper();
        $this->info("$credites rechargement(s) crédité(s), $abandonnes abandonné(s).");

        return self::SUCCESS;
    }
}
