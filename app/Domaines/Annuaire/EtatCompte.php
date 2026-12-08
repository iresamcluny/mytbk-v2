<?php

namespace App\Domaines\Annuaire;

/**
 * États d'un compte PG (§ 2.5). On ne supprime jamais un compte qui a de
 * l'historique : l'argent doit rester traçable.
 */
enum EtatCompte: string
{
    case Actif = 'actif';
    /** Bloqué par le PG lui-même (perte, se limiter) ou par un admin. « ZK » dans l'interface. */
    case Bloque = 'bloque';
    /** Départ, fin de scolarité, compte temporaire expiré. */
    case Desactive = 'desactive';
    case Archive = 'archive';

    public function libelle(): string
    {
        return match ($this) {
            self::Actif => 'Actif',
            self::Bloque => 'Bloqué (ZK)',
            self::Desactive => 'Désactivé',
            self::Archive => 'Archivé',
        };
    }

    /** Peut se connecter à MyTBK ? Un compte bloqué peut encore se connecter (pour recharger). */
    public function peutSeConnecter(): bool
    {
        return in_array($this, [self::Actif, self::Bloque], true);
    }
}
