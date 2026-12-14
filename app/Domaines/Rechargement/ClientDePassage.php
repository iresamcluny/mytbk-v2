<?php

namespace App\Domaines\Rechargement;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;

/**
 * Le « client de passage » : un compte technique du compte Asso, pour
 * quelqu'un qui n'a pas de compte et paie sa conso par QR code HelloAsso.
 *
 * Le paiement le crédite, puis la caisse le buque aussitôt : son solde
 * revient à zéro et chaque conso passe par le Journal comme les autres (stock,
 * exports compta). Il est « archivé » : il n'apparaît dans aucune recherche
 * ni liste de PG, ne se connecte pas (pas de mot de passe) et n'a pas de
 * donnée personnelle. Son solde doit rester à zéro ; s'il ne l'est pas,
 * un paiement n'a pas été buqué (voir l'historique, `rechargement.passage_non_buque`).
 */
class ClientDePassage
{
    public const EMAIL = 'client-de-passage@mytbk.invalid';

    public function __construct(private Journal $journal) {}

    public function pg(): Pg
    {
        $pg = Pg::query()->where('email', self::EMAIL)->first() ?? Pg::forceCreate([
            'buque' => 'Client de passage',
            'email' => self::EMAIL,
            'etat' => EtatCompte::Archive,
            'avec_alcool' => true,
        ]);
        $this->journal->ouvrirCompte(Entite::Asso, $pg->id);

        return $pg;
    }

    public static function est(Pg $pg): bool
    {
        return $pg->email === self::EMAIL;
    }
}
