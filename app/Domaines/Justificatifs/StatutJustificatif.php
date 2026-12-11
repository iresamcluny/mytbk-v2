<?php

namespace App\Domaines\Justificatifs;

/** Où en est la vérification d'une pièce par les harpag's. */
enum StatutJustificatif: string
{
    case AVerifier = 'a_verifier';
    case Verifie = 'verifie';
    /** Le harpag's demande une autre pièce (illisible, mauvais montant…), avec un motif. */
    case ARefaire = 'a_refaire';

    public function libelle(): string
    {
        return match ($this) {
            self::AVerifier => 'À vérifier',
            self::Verifie => 'Vérifié',
            self::ARefaire => 'À refaire',
        };
    }
}
