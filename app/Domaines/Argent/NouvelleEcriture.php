<?php

namespace App\Domaines\Argent;

use DateTimeInterface;
use Illuminate\Support\Str;

/**
 * Ce qu'il faut pour enregistrer un mouvement dans le journal.
 * Les montants sont en centimes entiers : négatif = débit, positif = crédit.
 *
 * Utiliser les paramètres nommés, par exemple :
 *
 *     new NouvelleEcriture(
 *         entite: Entite::Asso,
 *         pgId: $client->id,
 *         type: TypeMouvement::Conso,
 *         montantCentimes: -250,
 *         canal: Canal::Caisse,
 *         operateurPgId: $serveur->id,
 *         piansId: $bar->id,
 *     );
 */
final class NouvelleEcriture
{
    public readonly string $uuid;

    public function __construct(
        public readonly Entite $entite,
        public readonly int $pgId,
        public readonly TypeMouvement $type,
        public readonly int $montantCentimes,
        public readonly Canal $canal,
        public readonly ?int $operateurPgId = null,
        public readonly ?int $piansId = null,
        public readonly ?int $caisseId = null,
        public readonly ?string $motif = null,
        ?string $uuid = null,
        public readonly ?string $lienUuid = null,
        public readonly ?int $lotId = null,
        public readonly ?DateTimeInterface $effectueLe = null,
        // Seule exception au découvert : la contestation bancaire d'une
        // recharge (§ 3.10). Ne jamais l'utiliser ailleurs sans décision écrite.
        public readonly bool $autoriserSousLeDecouvert = false,
        // Rempli uniquement par Journal::annuler.
        public readonly ?int $annuleMouvementId = null,
        // Détail d'un buquage (conso uniquement) : la somme des lignes doit
        // être égale au montant débité.
        /** @var list<LigneBuquage> */
        public readonly array $lignes = [],
    ) {
        $this->uuid = $uuid ?? (string) Str::uuid();
    }
}
