<?php

/*
|--------------------------------------------------------------------------
| Configuration propre à MyTBK
|--------------------------------------------------------------------------
|
| Deux choses différentes ici :
|
| 1. Les secrets et réglages techniques (clé des PIN, etc.), lus dans le .env.
| 2. Les VALEURS PAR DÉFAUT des réglages métier (section « reglages »).
|    Ce ne sont que des valeurs par défaut : les admins iresam les changent
|    depuis l'admin, sans toucher au code (table `reglages`, historisée).
|    Règle : aucune valeur métier en dur ailleurs dans le code.
|    Lire un réglage : Reglages::valeur('argent.decouvert_asso_centimes').
|
| Chaque réglage a : une explication avec un exemple, une valeur par défaut,
| des bornes (min / max) qui empêchent les valeurs absurdes, et un type.
| Les montants sont TOUJOURS en centimes entiers.
|
*/

return [

    // Clé secrète des empreintes HMAC des PIN serveur (§ 2.4).
    'pin_cle' => env('MYTBK_PIN_CLE'),

    // Reverse proxy de confiance (IIS, § 19) : seul lui est cru pour l'adresse
    // IP réelle du client (X-Forwarded-For) et le HTTPS (X-Forwarded-Proto).
    'proxies_de_confiance' => array_values(array_filter(explode(',', (string) env('TRUSTED_PROXIES', '')))),

    'reglages' => [

        // --- Argent -------------------------------------------------------

        'argent.decouvert_asso_centimes' => [
            'explication' => 'Découvert autorisé sur le compte Asso (compte 1). Exemple : 5000 = une vente est refusée si le solde après la vente passe sous −50,00 €.',
            'defaut' => 5000,
            'min' => 0,
            'max' => 20000,
            'type' => 'centimes',
            'sensible' => true,
        ],

        'argent.decouvert_mp_centimes' => [
            'explication' => 'Découvert autorisé sur le compte MP (compte 2). Exemple : 5000 = −50,00 € au plus.',
            'defaut' => 5000,
            'min' => 0,
            'max' => 20000,
            'type' => 'centimes',
            'sensible' => true,
        ],

        // --- Caisse et PIN ------------------------------------------------

        'pin.essais_max' => [
            'explication' => 'Nombre d’essais de PIN ratés avant blocage temporaire de la caisse. Exemple : 3.',
            'defaut' => 3,
            'min' => 1,
            'max' => 10,
            'type' => 'entier',
            'sensible' => false,
        ],

        'pin.blocage_secondes' => [
            'explication' => 'Durée du blocage après trop d’essais de PIN ratés, en secondes. Exemple : 30.',
            'defaut' => 30,
            'min' => 5,
            'max' => 600,
            'type' => 'entier',
            'sensible' => false,
        ],

        'caisse.enrolement_minutes' => [
            'explication' => 'Durée de validité du code qui enregistre un PC comme caisse, en minutes. Exemple : 15.',
            'defaut' => 15,
            'min' => 1,
            'max' => 120,
            'type' => 'entier',
            'sensible' => false,
        ],

        'caisse.montant_max_centimes' => [
            'explication' => 'Montant maximum d’un seul buquage en caisse, en centimes. Évite une faute de frappe à 300 €. Exemple : 5000 = 50,00 €.',
            'defaut' => 5000,
            'min' => 100,
            'max' => 50000,
            'type' => 'centimes',
            'sensible' => true,
        ],

        'caisse.annulation_immediate_secondes' => [
            'explication' => 'Pendant ce délai après un buquage, le serveur l’annule d’un appui, sans motif (bouton « Annuler » sous le message). Exemple : 10.',
            'defaut' => 10,
            'min' => 3,
            'max' => 60,
            'type' => 'entier',
            'sensible' => true,
        ],

        'caisse.annulation_serveur_minutes' => [
            'explication' => 'Jusqu’à ce délai, le serveur qui a buqué peut encore annuler, avec un motif. Au-delà : zident ou trésorier. Exemple : 15.',
            'defaut' => 15,
            'min' => 1,
            'max' => 120,
            'type' => 'entier',
            'sensible' => true,
        ],

        'caisse.clients_recents_minutes' => [
            'explication' => 'Les clients servis depuis ce nombre de minutes passent en tête de la recherche en caisse. Exemple : 60.',
            'defaut' => 60,
            'min' => 5,
            'max' => 600,
            'type' => 'entier',
            'sensible' => false,
        ],

        // --- Consos et stock (étape 6 bis) ------------------------------------

        'consos.jours_sans_vente' => [
            'explication' => 'Une conso sans aucune vente depuis ce nombre de jours est proposée au zident pour être masquée. Exemple : 90.',
            'defaut' => 90,
            'min' => 7,
            'max' => 365,
            'type' => 'entier',
            'sensible' => false,
        ],

        // --- Harpag's -----------------------------------------------------

        'harpags.montant_max_centimes' => [
            'explication' => 'Montant maximum d’un buquage fait par un harpag’s au nom d’un service, par PG et par ligne. Exemple : 20000 = 200,00 €.',
            'defaut' => 20000,
            'min' => 100,
            'max' => 100000,
            'type' => 'centimes',
            'sensible' => true,
        ],

        // --- Sans alcool ------------------------------------------------------

        'sans_alcool.duree_min_jours' => [
            'explication' => 'Durée minimale d’un « sans alcool » choisi ou imposé, en jours. Exemple : 7 = pas moins d’une semaine.',
            'defaut' => 7,
            'min' => 1,
            'max' => 365,
            'type' => 'entier',
            'sensible' => false,
        ],

        'sans_alcool.duree_max_jours' => [
            'explication' => 'Durée maximale d’un « sans alcool » choisi ou imposé, en jours. Exemple : 180 = six mois au plus ; ensuite il faut le renouveler.',
            'defaut' => 180,
            'min' => 1,
            'max' => 730,
            'type' => 'entier',
            'sensible' => false,
        ],

        // --- Mode service -------------------------------------------------

        // --- Accueil PG -----------------------------------------------------

        'exances.date' => [
            'explication' => 'Date de l’exance 0, au format AAAA-MM-JJ. Exemple : 2027-02-15 = à 12 jours de cette date, on fête l’exance des fam’s 12. Vide = pas d’exances à l’accueil.',
            'defaut' => null,
            'type' => 'date',
            'sensible' => false,
        ],

        'exances.tbk' => [
            'explication' => 'Tabagn’s dont on fête les exances, tel qu’écrit sur les comptes PG. Exemple : Cl.',
            'defaut' => 'Cl',
            'type' => 'texte',
            'sensible' => false,
        ],

        'exances.nombre_promos' => [
            'explication' => 'Nombre de prom’s (les plus récentes du tabagn’s) dont on fête les exances. Exemple : 2.',
            'defaut' => 2,
            'min' => 1,
            'max' => 4,
            'type' => 'entier',
            'sensible' => false,
        ],

        'mode_service.inactivite_minutes' => [
            'explication' => 'Retour automatique au mode PG après cette durée d’inactivité en mode service, en minutes. Exemple : 15.',
            'defaut' => 15,
            'min' => 1,
            'max' => 240,
            'type' => 'entier',
            'sensible' => false,
        ],

        // --- Données personnelles (RGPD, § 2.7) ----------------------------------

        'rgpd.responsable' => [
            'explication' => 'Responsable du traitement des données, affiché dans les pages Confidentialité et Mentions légales. Exemple : I-RESAM Cluny.',
            'defaut' => 'I-RESAM Cluny',
            'type' => 'texte',
            'longueur_max' => 120,
            'sensible' => false,
        ],

        'rgpd.adresse' => [
            'explication' => 'Adresse du siège de l’association (statuts, article 3). Exemple : Résidence Grignard, 20 rue Porte de Paris, 71250 Cluny.',
            'defaut' => 'Résidence Grignard, 20 rue Porte de Paris, 71250 Cluny',
            'type' => 'texte',
            'longueur_max' => 200,
            'sensible' => false,
        ],

        'rgpd.contact' => [
            'explication' => 'Adresse mail à laquelle un PG écrit pour ses données (accès, correction, effacement). Exemple : iresam.cluny@gmail.com.',
            'defaut' => 'iresam.cluny@gmail.com',
            'type' => 'texte',
            'longueur_max' => 120,
            'sensible' => false,
        ],

        'rgpd.hebergeur' => [
            'explication' => 'Où tourne le site, pour les mentions légales. Exemple : serveur de l’association, dans ses locaux à Cluny.',
            'defaut' => 'Serveur de l’association, dans ses locaux à Cluny',
            'type' => 'texte',
            'longueur_max' => 200,
            'sensible' => false,
        ],

        'rgpd.referent' => [
            'explication' => 'Responsable RGPD de l’année, nommé à la passation (prénom et buque, par exemple). Vide = on ne montre que le mail de contact.',
            'defaut' => null,
            'type' => 'texte',
            'facultatif' => true,
            'longueur_max' => 120,
            'sensible' => false,
        ],

        'rgpd.ip_conservation_mois' => [
            'explication' => 'Les adresses IP notées dans l’historique sont effacées après ce nombre de mois (recommandation CNIL : 6 mois à 1 an). Exemple : 12.',
            'defaut' => 12,
            'min' => 1,
            'max' => 12,
            'type' => 'entier',
            'sensible' => true,
        ],

        'rgpd.import_conservation_jours' => [
            'explication' => 'Le fichier d’un import de comptes (noms, mails) est vidé après ce nombre de jours. Le lot et ses comptes restent. Exemple : 90.',
            'defaut' => 90,
            'min' => 7,
            'max' => 365,
            'type' => 'entier',
            'sensible' => true,
        ],

    ],

];
