<?php

namespace App\Domaines\Rechargement;

use App\Domaines\Argent\Exceptions\OperationRefusee;

/**
 * Contrat d'un prestataire de paiement en ligne (HelloAsso). L'intégration
 * réelle (appel de l'API, retour du paiement) viendra plus tard : elle
 * remplacera `PaiementEnLigneNonConfigure` dans le conteneur, et passera par
 * `Rechargements::crediterPaiementEnLigne` pour mettre l'argent sur le compte.
 */
interface PaiementEnLigne
{
    /**
     * Démarre un paiement et renvoie l'adresse où envoyer le PG.
     *
     * @throws OperationRefusee si le prestataire n'est pas prêt
     */
    public function demarrer(int $pgId, int $montantCentimes): string;
}
