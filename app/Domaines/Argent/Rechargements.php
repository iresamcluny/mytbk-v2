<?php

namespace App\Domaines\Argent;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Exceptions\OperationRefusee;
use App\Domaines\Droits\Permission;
use App\Domaines\Historique\Historique;
use App\Domaines\Reglages\Reglages;

/**
 * Rechargement d'un compte « à l'ancienne » (§ 3.2) : une personne qui a la
 * permission « Recharger à l'ancienne » (ou « Appro liquide MP » pour le
 * liquide du compte 2) crédite un PG après avoir encaissé du liquide, un
 * chèque, un virement ou une CB. Tout passe par le Journal, au nom de celui
 * qui l'a fait, avec la référence (n° de chèque, date du virement…) en motif.
 * On l'annule par contre-écriture (Journal::annuler), jamais autrement.
 *
 * Pas d'écran ici : la permission et la règle sont prêtes, l'écran viendra
 * avec l'étape 7. HelloAsso et SumUp, eux, créditeront seuls.
 */
class Rechargements
{
    public function __construct(private Journal $journal) {}

    public function peut(Pg $auteur, Entite $entite, MoyenDeRechargement $moyen): bool
    {
        if (! in_array($entite, $moyen->entites(), true)) {
            return false;
        }

        return $auteur->aLaPermission(Permission::RechargerALAncienne, null, $entite)
            || ($entite === Entite::Mp && $moyen === MoyenDeRechargement::Liquide && $auteur->aLaPermission(Permission::ApproLiquideMp, null, $entite));
    }

    /**
     * @throws OperationRefusee
     */
    public function crediter(Pg $auteur, Pg $client, Entite $entite, MoyenDeRechargement $moyen, int $centimes, ?string $reference = null, ?string $uuid = null): Mouvement
    {
        if (! in_array($entite, $moyen->entites(), true)) {
            throw new OperationRefusee($entite === Entite::Mp
                ? 'Le compte MP ne se recharge qu’en liquide.'
                : 'Ce moyen ne peut pas recharger ce compte.');
        }
        if (! $this->peut($auteur, $entite, $moyen)) {
            throw new OperationRefusee('Tu n’as pas le droit de faire ce rechargement.');
        }
        if (! $this->journal->aUnCompte($entite, $client->id)) {
            throw new OperationRefusee('Ce PG n’a pas de compte ici.');
        }

        $min = (int) Reglages::valeur('rechargement.montant_min_centimes');
        $max = (int) Reglages::valeur('rechargement.montant_max_centimes');
        if ($centimes < $min || $centimes > $max) {
            throw new OperationRefusee('Le montant doit être entre '.Montant::formater($min).' et '.Montant::formater($max).'.');
        }

        $reference = $reference !== null ? trim($reference) : null;
        $motif = $moyen->libelle().($reference ? ' : '.$reference : '');

        $mouvement = $this->journal->enregistrer(new NouvelleEcriture(
            entite: $entite,
            pgId: $client->id,
            type: $moyen->type(),
            montantCentimes: $centimes,
            canal: $moyen->canal(),
            operateurPgId: $auteur->id,
            motif: $motif,
            uuid: $uuid,
        ));

        Historique::noter('rechargement.ancienne', $client, ['entite' => $entite->libelle(), 'moyen' => $moyen->value, 'centimes' => $centimes, 'reference' => $reference], $auteur->id);

        return $mouvement;
    }
}
