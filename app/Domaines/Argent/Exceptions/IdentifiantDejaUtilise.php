<?php

namespace App\Domaines\Argent\Exceptions;

/**
 * L'identifiant d'opération (uuid) a déjà servi pour une AUTRE opération : un
 * autre PG ou un autre montant. Le plus souvent, l'opération d'avant est
 * passée mais sa réponse s'est perdue (mauvais réseau), et la page a gardé
 * son identifiant. L'écran en prend un nouveau et le dit (rien n'est écrit).
 */
class IdentifiantDejaUtilise extends OperationRefusee
{
    public function __construct()
    {
        parent::__construct('Cet identifiant d’opération est déjà utilisé pour une autre opération.');
    }
}
