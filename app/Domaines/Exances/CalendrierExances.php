<?php

namespace App\Domaines\Exances;

use App\Domaines\Reglages\Reglages;
use Illuminate\Support\Carbon;

/**
 * Le calendrier des exances : le décompte des jours, à partir d'une date
 * de début réglable dans l'admin (réglages « exances.debut » et
 * « exances.nombre »).
 *
 * Le jour de début porte l'exance N (le nombre réglé), le lendemain N − 1…
 * jusqu'à la dernière exance, 1. Sans date de début, pas de calendrier.
 */
class CalendrierExances
{
    /**
     * @return null|array{
     *     restantes: int,
     *     total: int,
     *     debut: Carbon,
     *     fin: Carbon,
     *     mois: array<string, list<array{date: Carbon, numero: int, etat: string}>>
     * }
     */
    public function calendrier(?Carbon $aujourdhui = null): ?array
    {
        $debut = Reglages::valeur('exances.debut');
        if (! $debut) {
            return null;
        }

        $aujourdhui = ($aujourdhui ?? now())->copy()->startOfDay();
        $total = (int) Reglages::valeur('exances.nombre');
        // Dates en français (« janvier 2027 »), quelle que soit la langue de l'appli.
        $debut = Carbon::createFromFormat('Y-m-d', $debut)->locale('fr')->startOfDay();

        $mois = [];
        $restantes = 0;
        for ($i = 0; $i < $total; $i++) {
            $date = $debut->copy()->addDays($i);
            $etat = match (true) {
                $date->lt($aujourdhui) => 'passee',
                $date->eq($aujourdhui) => 'aujourdhui',
                default => 'a_venir',
            };
            if ($etat !== 'passee') {
                $restantes++;
            }
            $mois[$date->translatedFormat('F Y')][] = ['date' => $date, 'numero' => $total - $i, 'etat' => $etat];
        }

        return [
            'restantes' => $restantes,
            'total' => $total,
            'debut' => $debut,
            'fin' => $debut->copy()->addDays($total - 1),
            'mois' => $mois,
        ];
    }
}
