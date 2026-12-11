<?php

namespace App\Domaines\Alcoolemie;

/**
 * Le calcul d'alcoolémie estimée, repris de l'ancien mytbk (alcool_utils.php).
 * Calcul pur : pas de base de données ici, le service Alcoolemie lui donne
 * les boissons.
 *
 * Le principe, minute par minute :
 * 1. chaque boisson passe peu à peu dans le sang : après un délai, la part
 *    absorbée suit 1 − e^(−k × minutes) ;
 * 2. le corps élimine une quantité fixe par minute (0,15 g/L par heure) ;
 *    au début d'une série de boissons, l'élimination démarre en retard et
 *    monte progressivement, pour ne pas écraser le premier pic ;
 * 3. le taux (g/L) = alcool en circulation (g) ÷ (poids × coefficient r).
 *
 * C'est une ESTIMATION : jamais une preuve ni un avis médical.
 */
final class ModeleAlcoolemie
{
    /** Masse volumique de l'éthanol, g/mL : une constante physique, pas un réglage. */
    private const DENSITE_ETHANOL = 0.789;

    /** Écart sous lequel le taux est dit « stable », en g/L (comme l'ancien site). */
    private const ECART_TENDANCE = 0.01;

    private const HORIZON_PIC_MINUTES = 180;

    private const HORIZON_CONDUITE_MINUTES = 24 * 60;

    private const FENETRE_TENDANCE_MINUTES = 10;

    public function __construct(private ParametresAlcoolemie $p) {}

    /** Alcool pur d'une boisson, en grammes. Exemple : 25 cl à 5,0 % → 9,9 g. */
    public static function grammes(int $volumeCl, int $degreDixiemes, int $quantite = 1): float
    {
        return $quantite * ($volumeCl * 10) * ($degreDixiemes / 1000) * self::DENSITE_ETHANOL;
    }

    public function coefficient(?string $sexe): float
    {
        return match ($sexe) {
            'h' => $this->p->coeffHomme,
            'f' => $this->p->coeffFemme,
            default => $this->p->coeffNeutre,
        };
    }

    /**
     * @param  list<Boisson>  $boissons  ce qui a été servi (historique)
     * @param  ?Boisson  $panier  ce que le serveur s'apprête à servir, ou null
     */
    public function evaluer(array $boissons, int $maintenant, ?float $poidsKg, ?string $sexe, ?Boisson $panier = null): StatutAlcoolemie
    {
        $profilComplet = $poidsKg !== null && in_array($sexe, ['h', 'f'], true);
        $volumeL = ($poidsKg ?? $this->p->poidsDefautKg) * $this->coefficient($sexe);
        $eliminationG = $this->p->eliminationGParLHeure / 60 * $volumeL;
        $minute = intdiv($maintenant, 60);
        $seuil = $this->p->seuilAlerteGParL;

        if ($boissons === [] && $panier === null) {
            return new StatutAlcoolemie(0.0, 0.0, 0, 'stable', 0, null, null, $seuil, $profilComplet);
        }

        $debut = $minute - $this->p->historiqueHeures * 60;
        foreach ($boissons as $b) {
            $debut = min($debut, intdiv($b->instant, 60));
        }

        $jusquaMaintenant = $this->simuler($boissons, $debut, $minute, $volumeL, $eliminationG, 0.0);
        $ethanol = $jusquaMaintenant['ethanol'];
        $actuel = $ethanol / $volumeL;

        $futur = $this->simuler($boissons, $minute, $minute + self::HORIZON_PIC_MINUTES, $volumeL, $eliminationG, $ethanol);
        [$pic, $minutesVersPic] = $this->pic($futur['taux'], $minute, $actuel);

        $plus10 = $futur['taux'][$minute + self::FENETRE_TENDANCE_MINUTES] ?? $actuel;
        $ecart = $plus10 - $actuel;
        $tendance = $ecart > self::ECART_TENDANCE ? 'hausse' : ($ecart < -self::ECART_TENDANCE ? 'baisse' : 'stable');

        $minutesAvantConduite = 0;
        if ($actuel > $this->p->seuilConduiteGParL) {
            $loin = $this->simuler($boissons, $minute, $minute + self::HORIZON_CONDUITE_MINUTES, $volumeL, $eliminationG, $ethanol);
            $minutesAvantConduite = self::HORIZON_CONDUITE_MINUTES;
            foreach ($loin['taux'] as $m => $taux) {
                if ($taux <= $this->p->seuilConduiteGParL) {
                    $minutesAvantConduite = $m - $minute;
                    break;
                }
            }
        }

        $picSiServi = null;
        $minutesVersPicSiServi = null;
        if ($panier !== null && $panier->ethanolG > 0) {
            $avecPanier = $this->simuler([...$boissons, $panier], $minute, $minute + self::HORIZON_PIC_MINUTES, $volumeL, $eliminationG, $ethanol);
            [$picSiServi, $minutesVersPicSiServi] = $this->pic($avecPanier['taux'], $minute, $actuel);
        }

        return new StatutAlcoolemie($actuel, $pic, $minutesVersPic, $tendance, $minutesAvantConduite, $picSiServi, $minutesVersPicSiServi, $seuil, $profilComplet);
    }

    /** @return array{0: float, 1: int} le taux le plus haut et dans combien de minutes */
    private function pic(array $taux, int $minuteDepart, float $tauxDepart): array
    {
        $pic = $tauxDepart;
        $minutePic = $minuteDepart;
        foreach ($taux as $minute => $valeur) {
            if ($valeur > $pic) {
                $pic = $valeur;
                $minutePic = $minute;
            }
        }

        return [$pic, $minutePic - $minuteDepart];
    }

    /**
     * Fait avancer le corps minute par minute, de $debut (exclu) à $fin.
     *
     * @param  list<Boisson>  $boissons
     * @return array{ethanol: float, taux: array<int, float>} alcool en circulation (g) à la fin, et taux (g/L) de chaque minute
     */
    private function simuler(array $boissons, int $debut, int $fin, float $volumeL, float $eliminationG, float $ethanolDepart): array
    {
        $ethanol = max(0.0, $ethanolDepart);
        $taux = [];
        $debuts = $this->debutsDeSerie($boissons, $eliminationG, $volumeL);

        for ($minute = $debut + 1; $minute <= $fin; $minute++) {
            $apresAbsorption = $ethanol + $this->absorbeA($boissons, $minute);
            $elimine = min($apresAbsorption, $eliminationG * $this->facteurEliminationDebut($debuts, $minute));
            $ethanol = max(0.0, $apresAbsorption - $elimine);
            $taux[$minute] = $ethanol / $volumeL;
        }

        return ['ethanol' => $ethanol, 'taux' => $taux];
    }

    /** Part d'une boisson passée dans le sang $minutes après le service (0 à 1). */
    private function fractionAbsorbee(float $minutes): float
    {
        if ($minutes <= $this->p->delaiAbsorptionMinutes) {
            return 0.0;
        }

        // Les boissons toutes fraîches passent un peu plus lentement (comme l'ancien site).
        $vitesse = $this->p->vitesseAbsorption * ($minutes < 10 ? 0.8 : ($minutes < 20 ? 0.9 : 1.0));

        return min(1.0, max(0.0, 1 - exp(-$vitesse * ($minutes - $this->p->delaiAbsorptionMinutes))));
    }

    /** Alcool (g) qui passe dans le sang pendant cette minute, toutes boissons confondues. */
    private function absorbeA(array $boissons, int $minute): float
    {
        $total = 0.0;
        foreach ($boissons as $b) {
            $depuis = ($minute * 60 - $b->instant) / 60;
            $delta = $this->fractionAbsorbee($depuis) - $this->fractionAbsorbee($depuis - 1);
            if ($delta > 0) {
                $total += $b->ethanolG * $delta;
            }
        }

        return $total;
    }

    /**
     * Début des séries : une boisson servie alors que le corps était
     * (presque) vide commence une série. On retient l'instant où son alcool
     * commence à passer dans le sang.
     *
     * @return list<int>
     */
    private function debutsDeSerie(array $boissons, float $eliminationG, float $volumeL): array
    {
        $parMinute = [];
        foreach ($boissons as $b) {
            $m = intdiv($b->instant, 60);
            if (! isset($parMinute[$m]) || $b->instant < $parMinute[$m]->instant) {
                $parMinute[$m] = $b;
            }
        }
        if ($parMinute === []) {
            return [];
        }
        ksort($parMinute);

        $seuilVide = self::ECART_TENDANCE * $volumeL;
        $charge = 0.0;
        $debuts = [];
        for ($minute = array_key_first($parMinute); $minute <= array_key_last($parMinute); $minute++) {
            if (isset($parMinute[$minute]) && $charge <= $seuilVide) {
                $debuts[] = $parMinute[$minute]->instant + (int) round($this->p->delaiAbsorptionMinutes * 60);
            }
            $charge = max(0.0, $charge + $this->absorbeA($boissons, $minute) - $eliminationG);
        }

        return $debuts;
    }

    /** 0 au début d'une série, puis monte jusqu'à 1 (élimination normale). */
    private function facteurEliminationDebut(array $debuts, int $minute): float
    {
        $reference = null;
        foreach ($debuts as $debut) {
            if ($debut > $minute * 60) {
                break;
            }
            $reference = $debut;
        }
        if ($reference === null) {
            return 1.0;
        }

        $depuis = ($minute * 60 - $reference) / 60;
        if ($depuis < $this->p->attenteEliminationMinutes) {
            return 0.0;
        }
        if ($depuis < $this->p->attenteEliminationMinutes + $this->p->rampeEliminationMinutes) {
            return ($depuis - $this->p->attenteEliminationMinutes) / $this->p->rampeEliminationMinutes;
        }

        return 1.0;
    }
}
