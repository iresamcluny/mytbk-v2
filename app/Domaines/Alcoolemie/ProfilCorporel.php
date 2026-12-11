<?php

namespace App\Domaines\Alcoolemie;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Historique\Historique;
use App\Domaines\Reglages\Reglages;
use Carbon\Carbon;

/**
 * Le poids et le sexe d'un PG, facultatifs, pour calculer son alcoolémie
 * estimée (§ 2.7). C'est lui seul qui les saisit, depuis « Mon compte ».
 *
 * Règles (réglages `alcoolemie.*`) :
 * - on peut ne rien remplir : le calcul prend alors des valeurs moyennes ;
 * - un changement (poids ou sexe) au plus tous les `profil_delai_jours`
 *   jours, la première saisie étant libre ;
 * - le poids ne varie pas de plus de `poids_variation_max_kg` d'un
 *   changement à l'autre, et reste entre `poids_min_kg` et `poids_max_kg` ;
 * - effacer est toujours possible (retrait de l'accord), mais ne remet pas
 *   le compteur à zéro : sinon on contournerait le délai.
 *
 * Le poids ne va JAMAIS dans l'historique : seulement « il a été changé ».
 */
class ProfilCorporel
{
    /** @throws ProfilRefuse */
    public function enregistrer(Pg $pg, ?int $poidsKg, ?string $sexe): void
    {
        if ($poidsKg === $pg->poids_kg && $sexe === $pg->sexe) {
            return;
        }

        if ($sexe !== null && ! in_array($sexe, ['h', 'f'], true)) {
            throw new ProfilRefuse('Choisis « homme » ou « femme », ou laisse vide.');
        }

        $prochain = $this->prochainChangement($pg);
        if ($prochain) {
            throw new ProfilRefuse('Tu pourras de nouveau changer ces informations à partir du '.$prochain->format('d/m/Y').'.');
        }

        if ($poidsKg !== null) {
            $min = (int) Reglages::valeur('alcoolemie.poids_min_kg');
            $max = (int) Reglages::valeur('alcoolemie.poids_max_kg');
            if ($poidsKg < $min || $poidsKg > $max) {
                throw new ProfilRefuse("Le poids doit être entre $min et $max kg.");
            }

            $variationMax = (int) Reglages::valeur('alcoolemie.poids_variation_max_kg');
            if ($pg->poids_kg !== null && abs($poidsKg - $pg->poids_kg) > $variationMax) {
                throw new ProfilRefuse("Le poids ne peut pas changer de plus de $variationMax kg d’un changement à l’autre.");
            }
        }

        $pg->forceFill(['poids_kg' => $poidsKg, 'sexe' => $sexe, 'profil_alcool_modifie_le' => now()])->save();
        Historique::noter('compte.profil_alcool_modifie', $pg, [], $pg->id);
    }

    /** Retire l'accord : poids et sexe effacés. La date du dernier changement reste. */
    public function effacer(Pg $pg): void
    {
        if ($pg->poids_kg === null && $pg->sexe === null) {
            return;
        }

        $pg->forceFill(['poids_kg' => null, 'sexe' => null])->save();
        Historique::noter('compte.profil_alcool_efface', $pg, [], $pg->id);
    }

    /** Quand le PG pourra de nouveau changer, ou null s'il peut le faire maintenant. */
    public function prochainChangement(Pg $pg): ?Carbon
    {
        if (! $pg->profil_alcool_modifie_le) {
            return null;
        }

        $date = $pg->profil_alcool_modifie_le->copy()->addDays((int) Reglages::valeur('alcoolemie.profil_delai_jours'));

        return $date->isFuture() ? $date : null;
    }
}
