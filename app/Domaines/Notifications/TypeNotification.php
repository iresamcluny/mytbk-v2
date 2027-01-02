<?php

namespace App\Domaines\Notifications;

/**
 * Les familles de notifications. Chaque PG choisit dans Mon compte celles
 * qu'il veut recevoir (colonne pg.notifications_coupees = celles qu'il a
 * coupées). Une famille coupée ne part ni dans le site, ni par mail, ni en push.
 * Les mails de sécurité (changement d'adresse, mot de passe oublié) n'en font pas partie.
 * Seule exception : « chaque buquage » est éteinte tant que le PG ne la demande
 * pas (colonne pg.notifications_buquage).
 */
enum TypeNotification: string
{
    case Compte = 'compte';
    case Buquage = 'buquage';
    case Recharge = 'recharge';
    case Envoi = 'envoi';
    case Commande = 'commande';
    case Sondage = 'sondage';
    case Amphi = 'amphi';
    case Annonce = 'annonce';
    case Contestation = 'contestation';
    case Role = 'role';

    public function libelle(): string
    {
        return match ($this) {
            self::Compte => 'Mon compte',
            self::Buquage => 'Chaque buquage',
            self::Recharge => 'Recharges',
            self::Envoi => 'Envois reçus',
            self::Commande => 'Commandes',
            self::Sondage => 'Sondages',
            self::Amphi => 'Amphis',
            self::Annonce => 'Annonces',
            self::Contestation => 'Contestations',
            self::Role => 'Rôles que je gère',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Buquage => 'Un avis à chaque fois que ton compte est buqué (bar, micromarché, boutique…).',
            self::Compte => 'Passage en négatif, compte bloqué (ZK) puis débloqué, buquage fait par les harpag’s.',
            self::Recharge => 'Ton compte a été rechargé (en ligne, en caisse ou à l’ancienne).',
            self::Envoi => 'Un PG t’a envoyé de l’argent.',
            self::Commande => 'Ta commande est prête.',
            self::Sondage => 'Nouveau sondage, rappel 24 h avant la fin, conso bloquée pour un vote manquant.',
            self::Amphi => 'Créneaux d’amphi ouverts pour toi, réservation confirmée, déplacée ou annulée.',
            self::Annonce => 'Une nouvelle annonce qui te concerne, quand celui qui la publie prévient.',
            self::Contestation => 'Réponse à ta contestation, contestation reçue.',
            self::Role => 'Rappel de vérifier les JC d’un niveau, niveau arrivé à expiration.',
        };
    }
}
