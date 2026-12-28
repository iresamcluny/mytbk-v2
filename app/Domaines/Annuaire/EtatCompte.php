<?php

namespace App\Domaines\Annuaire;

/**
 * États d'un PG (§ 2.5). On ne supprime jamais un compte qui a de
 * l'historique : l'argent doit rester traçable.
 *
 * Le ZK (blocage) n'est pas ici : il se pose compte par compte, Asso ou MP
 * (Pg::estZk, GestionComptes::changerZk).
 */
enum EtatCompte: string
{
    case Actif = 'actif';
    /** Départ, fin de scolarité, compte temporaire expiré. */
    case Desactive = 'desactive';
    case Archive = 'archive';

    public function libelle(): string
    {
        return match ($this) {
            self::Actif => 'Actif',
            self::Desactive => 'Désactivé',
            self::Archive => 'Archivé',
        };
    }

    /** Peut se connecter à MyTBK ? Même ZK, un PG se connecte (pour recharger). */
    public function peutSeConnecter(): bool
    {
        return $this === self::Actif;
    }
}
