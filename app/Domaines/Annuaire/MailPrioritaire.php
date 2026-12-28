<?php

namespace App\Domaines\Annuaire;

/**
 * Un mail que quelqu'un attend devant son écran (mot de passe oublié,
 * nouvelle adresse à confirmer) : il passe avant les envois de masse
 * (bienvenue de toute une prom's, annonce, sondage).
 *
 * Le worker lit cette file d'abord (deploiement/mytbk-file.service) ; une
 * tâche planifiée la vide aussi chaque minute (routes/console.php), pour un
 * serveur dont le worker n'a pas encore la nouvelle commande.
 */
trait MailPrioritaire
{
    /** @return array<string, string> */
    public function viaQueues(): array
    {
        return ['mail' => 'prioritaire'];
    }
}
