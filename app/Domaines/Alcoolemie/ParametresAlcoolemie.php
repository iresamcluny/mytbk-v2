<?php

namespace App\Domaines\Alcoolemie;

use App\Domaines\Reglages\Reglages;

/**
 * Les constantes du modèle, lues dans les réglages (rien en dur, § 6).
 * Unités du modèle : g/L pour le sang, minutes pour le temps.
 */
final class ParametresAlcoolemie
{
    public function __construct(
        public readonly float $seuilAlerteGParL,
        public readonly float $seuilConduiteGParL,
        public readonly float $eliminationGParLHeure,
        public readonly float $coeffHomme,
        public readonly float $coeffFemme,
        public readonly float $coeffNeutre,
        public readonly float $poidsDefautKg,
        public readonly float $delaiAbsorptionMinutes,
        public readonly float $vitesseAbsorption,
        public readonly float $attenteEliminationMinutes,
        public readonly float $rampeEliminationMinutes,
        public readonly int $historiqueHeures,
    ) {}

    public static function depuisReglages(): self
    {
        return new self(
            seuilAlerteGParL: Reglages::valeur('alcoolemie.seuil_cg_par_l') / 100,
            seuilConduiteGParL: Reglages::valeur('alcoolemie.seuil_conduite_cg_par_l') / 100,
            eliminationGParLHeure: Reglages::valeur('alcoolemie.elimination_cg_par_l_heure') / 100,
            coeffHomme: Reglages::valeur('alcoolemie.coeff_homme_milliemes') / 1000,
            coeffFemme: Reglages::valeur('alcoolemie.coeff_femme_milliemes') / 1000,
            coeffNeutre: Reglages::valeur('alcoolemie.coeff_neutre_milliemes') / 1000,
            poidsDefautKg: (float) Reglages::valeur('alcoolemie.poids_defaut_kg'),
            delaiAbsorptionMinutes: (float) Reglages::valeur('alcoolemie.absorption_delai_minutes'),
            vitesseAbsorption: Reglages::valeur('alcoolemie.absorption_vitesse_milliemes') / 1000,
            attenteEliminationMinutes: (float) Reglages::valeur('alcoolemie.elimination_attente_minutes'),
            rampeEliminationMinutes: (float) Reglages::valeur('alcoolemie.elimination_rampe_minutes'),
            historiqueHeures: (int) Reglages::valeur('alcoolemie.historique_heures'),
        );
    }
}
