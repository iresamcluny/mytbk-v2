<?php

namespace App\Domaines\Argent;

/**
 * Les deux entités comptables, complètement séparées (§ 3.6).
 *
 * - Asso = compte 1 : rechargé par carte (HelloAsso, SumUp), base principale.
 * - MP   = compte 2 : liquide uniquement, encaissé par le service MP,
 *          base séparée (connexion « mp ») pour la purge annuelle.
 *
 * Deux soldes indépendants par PG, jamais additionnés ni compensés.
 */
enum Entite: int
{
    case Asso = 1;
    case Mp = 2;

    public function libelle(): string
    {
        return match ($this) {
            self::Asso => 'Asso',
            self::Mp => 'MP',
        };
    }

    /** Nom de la connexion à la base qui contient le journal de cette entité. */
    public function connexion(): string
    {
        return match ($this) {
            self::Asso => config('database.default'),
            self::Mp => 'mp',
        };
    }

    /** Clé du réglage du découvert autorisé pour cette entité. */
    public function cleReglageDecouvert(): string
    {
        return match ($this) {
            self::Asso => 'argent.decouvert_asso_centimes',
            self::Mp => 'argent.decouvert_mp_centimes',
        };
    }
}
