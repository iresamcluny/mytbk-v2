<?php

namespace App\Domaines\Argent;

/**
 * Types de mouvement du journal comptable (§ 3.1). Explicites : plus de
 * description en texte libre pour savoir ce qu'est une ligne.
 *
 * Signe du montant : négatif = débit du PG, positif = crédit du PG.
 */
enum TypeMouvement: string
{
    case Conso = 'conso';
    case BuquageService = 'buquage_service';
    case BuquageLibre = 'buquage_libre';
    case RechargeCb = 'recharge_cb';
    case ApproEspeces = 'appro_especes';
    case ApproCheque = 'appro_cheque';
    case ApproVirement = 'appro_virement';
    case Remboursement = 'remboursement';
    case Offert = 'offert';
    case Perte = 'perte';
    case Ajustement = 'ajustement';
    case Annulation = 'annulation';
    case Envoi = 'envoi';
    case ReportANouveau = 'report_a_nouveau';

    public function libelle(): string
    {
        return match ($this) {
            self::Conso => 'Conso',
            self::BuquageService => 'Buquage pour un service',
            self::BuquageLibre => 'Buquage libre',
            self::RechargeCb => 'Recharge CB',
            self::ApproEspeces => 'Appro espèces',
            self::ApproCheque => 'Appro chèque',
            self::ApproVirement => 'Appro virement',
            self::Remboursement => 'Remboursement',
            self::Offert => 'Offert',
            self::Perte => 'Perte',
            self::Ajustement => 'Ajustement',
            self::Annulation => 'Annulation',
            self::Envoi => 'Envoi entre PG',
            self::ReportANouveau => 'Report à nouveau',
        };
    }

    /**
     * Sens autorisé du montant : 'debit' (< 0), 'credit' (> 0) ou 'les_deux'.
     */
    public function sens(): string
    {
        return match ($this) {
            self::Conso, self::BuquageService => 'debit',
            self::RechargeCb, self::ApproEspeces, self::ApproCheque, self::ApproVirement => 'credit',
            // Un remboursement rend de l'argent au PG (crédit), ou débite le
            // PG avant un remboursement chez le prestataire (§ 3.10) : les deux.
            self::Remboursement => 'les_deux',
            // Offert et perte : la conso est enregistrée à 0 € côté PG par la
            // caisse (étape 2) ; ici on garde un sens libre pour les ajustements.
            self::Offert, self::Perte => 'les_deux',
            self::Ajustement, self::Annulation, self::Envoi, self::ReportANouveau => 'les_deux',
            // Buquage libre du trésorier : un débit le plus souvent, un crédit pour rendre.
            self::BuquageLibre => 'les_deux',
        };
    }

    /**
     * Ce débit est-il refusé quand le PG a mis son compte en mode absence ?
     * Oui pour ce qui se buque ou s'envoie (conso, buquage libre, envoi à un
     * PG). Non pour les opérations de trésorerie (annulation, ajustement, remboursement,
     * report à nouveau) : elles corrigent le compte, elles ne le dépensent pas.
     */
    public function refuseEnModeAbsence(): bool
    {
        return in_array($this, [self::Conso, self::BuquageLibre, self::Envoi], true);
    }

    /**
     * Entités où ce type est permis. Règles du § 3.2 et 3.6 :
     * aucune recharge CB sur le compte 2 (MP).
     *
     * @return list<Entite>
     */
    public function entitesAutorisees(): array
    {
        return match ($this) {
            self::RechargeCb => [Entite::Asso],
            default => [Entite::Asso, Entite::Mp],
        };
    }
}
