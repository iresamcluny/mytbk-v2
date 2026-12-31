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

    // Tabagn's réunis : ancien nom => nom gardé. Un import ou une création de
    // compte range l'ancien nom sous le nouveau (docs/guides/reunir-deux-tabagns.md).
    'tabagns_reunis' => ['KIN' => 'Ai'],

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

        'argent.buquage_libre_max_centimes' => [
            'explication' => 'Montant maximum d’un buquage libre de trésorier (débit ou crédit, montant et description libres, motif obligatoire). Au-delà, faire deux opérations ou passer par l’admin. Exemple : 20000 = 200,00 €.',
            'defaut' => 20000,
            'min' => 100,
            'max' => 500000,
            'type' => 'centimes',
            'sensible' => true,
        ],

        'argent.rappel_negatss_actif' => [
            'explication' => '1 = un mail prévient chaque PG encore en négatif à l’heure du rappel (une fois par soirée), pour qu’il recharge avant le blocage. 0 = pas de mail (l’alerte reste sur l’accueil).',
            'defaut' => 1,
            'min' => 0,
            'max' => 1,
            'type' => 'entier',
            'sensible' => false,
        ],

        'argent.heure_rappel_negatss' => [
            'explication' => 'Heure du mail de rappel aux PG en négatif, avant l’heure de blocage. Exemple : 0 = à minuit.',
            'defaut' => 0,
            'min' => 0,
            'max' => 23,
            'type' => 'entier',
            'sensible' => false,
        ],

        'argent.envoi_essais_mot_de_passe' => [
            'explication' => 'Envois entre PG : nombre de mots de passe faux permis avant que l’envoi soit bloqué (voir la durée juste en dessous). Exemple : 5.',
            'defaut' => 5,
            'min' => 3,
            'max' => 10,
            'type' => 'entier',
            'sensible' => true,
        ],

        'argent.envoi_blocage_minutes' => [
            'explication' => 'Envois entre PG : durée du blocage après trop de mots de passe faux, en minutes. Exemple : 15.',
            'defaut' => 15,
            'min' => 5,
            'max' => 1440,
            'type' => 'entier',
            'sensible' => true,
        ],

        'argent.envoi_alerte_minutes' => [
            'explication' => 'Envois entre PG : un envoi du même montant qu’une recharge faite moins de X minutes avant est signalé « à vérifier » au trésorier (argent volé que l’on fait passer à un autre). Exemple : 60.',
            'defaut' => 60,
            'min' => 0,
            'max' => 1440,
            'type' => 'entier',
            'sensible' => true,
        ],

        'argent.heure_blocage_negatss' => [
            'explication' => 'Heure de coupure : un compte encore en négatif à cette heure est bloqué (ZK) ; il est débloqué dès que ses soldes ne sont plus négatifs. Exemple : 3 = blocage à 3 h du matin.',
            'defaut' => 3,
            'min' => 0,
            'max' => 23,
            'type' => 'entier',
            'sensible' => true,
        ],

        'argent.blocage_negatss_des_le' => [
            'explication' => 'Pour repousser le blocage des négatifs : aucun compte n’est bloqué avant l’heure de coupure de ce jour-là (format AAAA-MM-JJ). Exemple : 2027-01-05 = premier blocage dans la nuit du 4 au 5. Ensuite il reprend tout seul chaque nuit. Vide = pas de report.',
            'defaut' => null,
            'type' => 'date',
            'sensible' => true,
        ],

        // --- Caisse et PIN ------------------------------------------------

        'pin.longueur' => [
            'explication' => 'Nombre de chiffres du PIN serveur, de 3 à 6. Exemple : 3. Moins il y a de chiffres, plus c’est rapide en caisse, mais plus la limite d’essais compte. Si tu changes cette valeur, les PIN déjà générés avec une autre longueur ne marchent plus : chaque serveur en génère un nouveau dans « Mon PIN serveur ».',
            'defaut' => 3,
            'min' => 3,
            'max' => 6,
            'type' => 'entier',
            'sensible' => true,
        ],

        'pin.delai_changement_heures' => [
            'explication' => 'Délai minimum entre deux changements de PIN serveur par la même personne, en heures. Exemple : 24 (une fois par jour). Sans ça, quelqu’un pourrait régénérer son PIN en boucle jusqu’à découvrir quels PIN existent déjà (le système refuse les PIN pris). 0 = pas de limite. Un PIN devenu inutilisable (longueur changée) peut toujours être remplacé.',
            'defaut' => 24,
            'min' => 0,
            'max' => 168,
            'type' => 'entier',
            'sensible' => false,
        ],

        'pin.essais_max' => [
            'explication' => 'Nombre d’essais de PIN ratés avant blocage temporaire de la caisse. Exemple : 3.',
            'defaut' => 3,
            'min' => 1,
            'max' => 10,
            'type' => 'entier',
            'sensible' => false,
        ],

        'pin.blocage_secondes' => [
            'explication' => 'Durée du blocage après trop d’essais de PIN ratés, en secondes. Exemple : 30. Si les essais ratés continuent, chaque blocage dure le double du précédent.',
            'defaut' => 30,
            'min' => 5,
            'max' => 600,
            'type' => 'entier',
            'sensible' => false,
        ],

        'pin.blocage_max_secondes' => [
            'explication' => 'Durée la plus longue d’un blocage de caisse quand les essais de PIN ratés s’enchaînent, en secondes. Exemple : 600 (10 minutes). Le blocage double à chaque fois (30 s, 1 min, 2 min…) jusqu’à cette durée, et repart de zéro dès qu’un serveur du bar tape son bon PIN.',
            'defaut' => 600,
            'min' => 30,
            'max' => 3600,
            'type' => 'entier',
            'sensible' => false,
        ],

        'caisse.hors_ligne_actif' => [
            'explication' => '1 = mode hors ligne de la caisse : pendant une coupure, une caisse déjà ouverte continue de buquer et envoie tout au retour du réseau. Elle garde pour cela une copie des comptes (noms, soldes) sur l’appareil. 0 = éteint : sans réseau, on ne buque pas (feuille papier).',
            'defaut' => 1,
            'min' => 0,
            'max' => 1,
            'type' => 'entier',
            'sensible' => true,
        ],

        'caisse.hors_ligne_plafond_centimes' => [
            'explication' => 'Ce qu’une même personne peut consommer au plus pendant une coupure, en centimes (les soldes affichés datent d’avant la coupure). Exemple : 1000 = 10,00 €.',
            'defaut' => 1000,
            'min' => 0,
            'max' => 10000,
            'type' => 'centimes',
            'sensible' => true,
        ],

        'caisse.hors_ligne_copie_heures' => [
            'explication' => 'Au-delà de ce nombre d’heures sans réseau, la copie des comptes gardée par la caisse est effacée et on ne buque plus hors ligne. Exemple : 24.',
            'defaut' => 24,
            'min' => 1,
            'max' => 72,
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

        'caisse.resultats_recherche' => [
            'explication' => 'Nombre de noms proposés au plus par la recherche du client en caisse. Peu de noms = liste lisible sur téléphone, clavier ouvert. Exemple : 5.',
            'defaut' => 5,
            'min' => 3,
            'max' => 15,
            'type' => 'entier',
            'sensible' => false,
        ],

        // --- Commandes (service burger, § 5) --------------------------------

        'commandes.articles_max' => [
            'explication' => 'Nombre de consos au plus dans une seule commande (une commande de 30 burgers se coupe en deux tickets). Exemple : 20.',
            'defaut' => 20,
            'min' => 1,
            'max' => 100,
            'type' => 'entier',
            'sensible' => false,
        ],

        'commandes.heure_nouveau_jour' => [
            'explication' => 'Heure à partir de laquelle les tickets repartent à 001 (la journée de service ne change pas à minuit : un service qui finit à 1 h reste dans la même journée). Exemple : 5 = nouvelle journée à 5 h du matin.',
            'defaut' => 5,
            'min' => 0,
            'max' => 12,
            'type' => 'entier',
            'sensible' => false,
        ],

        'commandes.attente_orange_minutes' => [
            'explication' => 'Une commande qui attend depuis plus de ce délai passe en orange sur l’écran cuisine. Exemple : 8 = orange après 8 minutes.',
            'defaut' => 8,
            'min' => 1,
            'max' => 120,
            'type' => 'entier',
            'sensible' => false,
        ],

        'commandes.attente_rouge_minutes' => [
            'explication' => 'Une commande qui attend depuis plus de ce délai passe en rouge sur l’écran cuisine. Exemple : 15 = rouge après 15 minutes.',
            'defaut' => 15,
            'min' => 2,
            'max' => 240,
            'type' => 'entier',
            'sensible' => false,
        ],

        'commandes.suivi_termine_minutes' => [
            'explication' => 'Combien de temps une commande retirée ou annulée reste affichée sur l’accueil MyTBK du client (ensuite, elle n’est plus que dans « Mes commandes »). Exemple : 60.',
            'defaut' => 60,
            'min' => 1,
            'max' => 1440,
            'type' => 'entier',
            'sensible' => false,
        ],

        'commandes.retirees_visibles_minutes' => [
            'explication' => 'Combien de temps une commande retirée reste visible sur l’écran cuisine (pour la remettre « prête » en cas d’erreur d’appui). Exemple : 30.',
            'defaut' => 30,
            'min' => 1,
            'max' => 240,
            'type' => 'entier',
            'sensible' => false,
        ],

        // --- Rechargement des comptes (étape 7, préparation) ---------------------

        'rechargement.montant_min_centimes' => [
            'explication' => 'Montant minimum d’un rechargement À L’ANCIENNE, fait par un harpag’s ou un trésorier (liquide, chèque, virement, CB harpag’s). Ne compte pas pour « Recharger mon compte » ni pour le QR code en caisse : leur minimum est rechargement.en_ligne_min_centimes. Exemple : 500 = 5,00 €.',
            'defaut' => 500,
            'min' => 100,
            'max' => 100000,
            'type' => 'centimes',
            'sensible' => true,
        ],

        'rechargement.montant_max_centimes' => [
            'explication' => 'Montant maximum d’un rechargement À L’ANCIENNE (liquide, chèque, virement, CB harpag’s). Le maximum en ligne est rechargement.en_ligne_max_centimes. Exemple : 20000 = 200,00 €.',
            'defaut' => 20000,
            'min' => 100,
            'max' => 500000,
            'type' => 'centimes',
            'sensible' => true,
        ],

        'rechargement.helloasso_actif' => [
            'explication' => '1 = le rechargement en ligne par HelloAsso est ouvert aux PG (compte Asso seulement : jamais de CB sur le compte MP). 0 = fermé. Il faut aussi remplir la partie « HelloAsso (paiement en ligne) ».',
            'defaut' => 0,
            'min' => 0,
            'max' => 1,
            'type' => 'entier',
            'sensible' => true,
        ],

        'rechargement.qr_caisse_actif' => [
            'explication' => '1 = la caisse en mode service (bars du compte Asso) peut afficher un QR code HelloAsso : le client le scanne, paie sur son téléphone, et son compte est crédité dès que le paiement est confirmé. 0 = bouton caché. Solution temporaire en attendant un terminal de paiement ; il faut aussi que le rechargement en ligne soit ouvert.',
            'defaut' => 0,
            'min' => 0,
            'max' => 1,
            'type' => 'entier',
            'sensible' => true,
        ],

        'rechargement.en_ligne_min_centimes' => [
            'explication' => 'Montant minimum d’un rechargement EN LIGNE par HelloAsso : page « Recharger mon compte » du PG et QR code en caisse. Exemple : 500 = 5,00 €.',
            'defaut' => 500,
            'min' => 100,
            'max' => 100000,
            'type' => 'centimes',
            'sensible' => true,
        ],

        'rechargement.en_ligne_max_centimes' => [
            'explication' => 'Montant maximum d’un rechargement EN LIGNE par HelloAsso : page « Recharger mon compte » du PG et QR code en caisse. Exemple : 15000 = 150,00 €.',
            'defaut' => 15000,
            'min' => 100,
            'max' => 500000,
            'type' => 'centimes',
            'sensible' => true,
        ],

        'rechargement.bouton_accueil_max_centimes' => [
            'explication' => 'Le bouton « Recharger mon compte » de l’accueil est affiché à côté d’« Envoyer à un PG » tant que le solde du compte Asso du PG ne dépasse pas ce montant ; au-dessus, il disparaît de l’accueil (pour l’alléger quand on n’en a pas besoin). La page « Recharger mon compte » reste ouverte à tous. Exemple : 4000 = 40,00 €.',
            'defaut' => 4000,
            'min' => 0,
            'max' => 500000,
            'type' => 'centimes',
        ],

        'rechargement.en_ligne_essais_par_heure' => [
            'explication' => 'Nombre de paiements en ligne ouverts en une heure pour le compte d’un même PG, depuis « Recharger mon compte » ou par QR code en caisse (protège contre les abus). La conso payée sans compte a son propre réglage : rechargement.qr_sans_compte_par_heure. Exemple : 10.',
            'defaut' => 10,
            'min' => 1,
            'max' => 100,
            'type' => 'entier',
            'sensible' => false,
        ],

        'rechargement.qr_sans_compte_par_heure' => [
            'explication' => 'Nombre de QR codes « Pas de compte ? » (conso payée par quelqu’un qui n’a pas de compte) qu’un même serveur peut afficher en une heure. Évite qu’un compte volé ouvre des milliers de paiements chez HelloAsso. À monter pour un gros gala. Exemple : 100.',
            'defaut' => 100,
            'min' => 1,
            'max' => 1000,
            'type' => 'entier',
            'sensible' => false,
        ],

        'rechargement.en_ligne_expiration_minutes' => [
            'explication' => 'Après ce délai, un paiement en ligne commencé mais pas payé est marqué « abandonné » (un paiement qui arrive quand même plus tard est crédité). Exemple : 60.',
            'defaut' => 60,
            'min' => 15,
            'max' => 1440,
            'type' => 'entier',
            'sensible' => false,
        ],

        // --- HelloAsso : où va l'argent payé en ligne -------------------------

        'helloasso.organisation' => [
            'explication' => 'Où va l’argent : le nom court de l’organisation HelloAsso qui encaisse, tel qu’il apparaît dans son adresse (helloasso.com/associations/nom-court). Exemple : i-resam-cluny. Changer d’organisation = changer aussi l’identifiant et le secret d’API ci-dessous, de préférence quand aucun paiement n’est en cours.',
            'defaut' => null,
            'type' => 'texte',
            'facultatif' => true,
            'longueur_max' => 120,
            'sensible' => true,
        ],

        'helloasso.client_id' => [
            'explication' => 'Identifiant d’API (clientId) de cette organisation, dans HelloAsso : Mon compte > Intégrations et API. Il doit avoir le droit « Checkout ».',
            'defaut' => null,
            'type' => 'texte',
            'facultatif' => true,
            'longueur_max' => 120,
            'sensible' => true,
        ],

        'helloasso.client_secret' => [
            'explication' => 'Secret d’API (clientSecret) de cette organisation. Stocké chiffré et jamais réaffiché : taper le nouveau pour le remplacer.',
            'defaut' => null,
            'type' => 'texte',
            'facultatif' => true,
            'longueur_max' => 200,
            'sensible' => false,
            'secret' => true,
            'chiffre' => true,
        ],

        'helloasso.bac_a_sable' => [
            'explication' => '1 = utiliser le bac à sable de HelloAsso (faux paiements, pour tester sur le site de test). 0 = vrais paiements. Les identifiants d’API ne sont pas les mêmes dans les deux.',
            'defaut' => 0,
            'min' => 0,
            'max' => 1,
            'type' => 'entier',
            'sensible' => true,
        ],

        'helloasso.cle_signature' => [
            'explication' => 'Clé de signature des notifications (signatureKey), si HelloAsso en a donné une. Vide = pas de vérification de signature (le paiement est de toute façon relu chez HelloAsso avant tout crédit). Stockée chiffrée.',
            'defaut' => null,
            'type' => 'texte',
            'facultatif' => true,
            'longueur_max' => 200,
            'sensible' => false,
            'secret' => true,
            'chiffre' => true,
        ],

        'helloasso.ip_autorisees' => [
            'explication' => 'Adresses IP d’où HelloAsso envoie ses notifications, séparées par des virgules (production : 51.138.206.200 ; bac à sable : 4.233.135.234). Vide = pas de filtre. À ne remplir que si le serveur voit la vraie adresse du visiteur (proxy bien réglé).',
            'defaut' => null,
            'type' => 'texte',
            'facultatif' => true,
            'longueur_max' => 200,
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

        'consos.image_taille_max_mo' => [
            'explication' => 'Poids maximum de l’image envoyée pour une tuile de caisse (logo d’une bière…), en Mo. Elle est ensuite recompressée et réduite. Exemple : 5.',
            'defaut' => 5,
            'min' => 1,
            'max' => 20,
            'type' => 'entier',
            'sensible' => false,
        ],

        'consos.image_cote_max_px' => [
            'explication' => 'Côté maximum, en pixels, de l’image gardée pour une tuile de caisse : une image plus grande est réduite à l’envoi. Exemple : 256 = nette sur la tuile et très légère.',
            'defaut' => 256,
            'min' => 96,
            'max' => 512,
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

        // --- Justificatifs --------------------------------------------------

        'justificatifs.taille_max_mo' => [
            'explication' => 'Taille maximale d’un justificatif (photo ou PDF), en Mo. Exemple : 8 = une photo de téléphone passe, un scan en très haute définition non.',
            'defaut' => 8,
            'min' => 1,
            'max' => 20,
            'type' => 'entier',
            'sensible' => false,
        ],

        // --- Carte bleue de l'asso -----------------------------------------

        'carte_bleue.tolerance_jours' => [
            'explication' => 'Écart de jours accepté entre la date d’une dépense déclarée et celle de la ligne du relevé bancaire pour les rapprocher (le débit arrive souvent après l’achat). Exemple : 3 = une dépense du lundi se rapproche d’un débit jusqu’au jeudi.',
            'defaut' => 3,
            'min' => 0,
            'max' => 15,
            'type' => 'entier',
            'sensible' => false,
        ],

        // --- Stock et fûts ----------------------------------------------------

        'stock.fut_alerte_pourcent' => [
            'explication' => 'Sous ce pourcentage de fût restant, la caisse le signale (« bientôt vide ») pour préparer le changement. Exemple : 15 = alerte quand il reste moins de 15 % du fût.',
            'defaut' => 15,
            'min' => 1,
            'max' => 50,
            'type' => 'entier',
            'sensible' => false,
        ],

        // --- Amphis (réservation d'amphi, § 5 quinquies) ----------------------

        'amphis.duree_min_minutes' => [
            'explication' => 'Durée minimale d’un créneau d’amphi, en minutes. Exemple : 5.',
            'defaut' => 5,
            'min' => 1,
            'max' => 60,
            'type' => 'entier',
            'sensible' => false,
        ],

        'amphis.duree_max_minutes' => [
            'explication' => 'Durée maximale d’un créneau d’amphi, en minutes. Exemple : 30 = une présentation de 30 minutes au plus.',
            'defaut' => 30,
            'min' => 5,
            'max' => 240,
            'type' => 'entier',
            'sensible' => false,
        ],

        'amphis.pas_minutes' => [
            'explication' => 'Les créneaux se réservent par pas de ce nombre de minutes. Exemple : 5 = 14 h 00, 14 h 05, 14 h 10… et des durées de 5, 10, 15 minutes…',
            'defaut' => 5,
            'min' => 1,
            'max' => 30,
            'type' => 'entier',
            'sensible' => false,
        ],

        'amphis.creneaux_par_personne' => [
            'explication' => 'Nombre de créneaux qu’un PG peut avoir dans une même plage. Exemple : 1.',
            'defaut' => 1,
            'min' => 1,
            'max' => 10,
            'type' => 'entier',
            'sensible' => false,
        ],

        'amphis.depot_pdf_minutes_avant' => [
            'explication' => 'Le PDF se dépose ou se remplace jusqu’à ce nombre de minutes avant le début de la plage. Ensuite seul le gestionnaire peut ajouter un fichier. Exemple : 10.',
            'defaut' => 10,
            'min' => 0,
            'max' => 1440,
            'type' => 'entier',
            'sensible' => false,
        ],

        'amphis.annulation_minutes_avant' => [
            'explication' => 'Un PG peut annuler sa réservation jusqu’à ce nombre de minutes avant le début de la plage. Exemple : 0 = jusqu’au début de la plage.',
            'defaut' => 0,
            'min' => 0,
            'max' => 10080,
            'type' => 'entier',
            'sensible' => false,
        ],

        'amphis.pdf_taille_max_mo' => [
            'explication' => 'Taille maximale d’un PDF de présentation, en Mo. Exemple : 10. Attention : l’envoi est aussi limité à 12 Mo par Livewire (config/livewire.php) et par PHP (upload_max_filesize) ; pour monter plus haut, il faut changer ces deux limites.',
            'defaut' => 10,
            'min' => 1,
            'max' => 100,
            'type' => 'entier',
            'sensible' => false,
        ],

        'amphis.pdf_conservation_jours' => [
            'explication' => 'Les PDF sont effacés ce nombre de jours après la fin de la plage. Exemple : 7 = une semaine.',
            'defaut' => 7,
            'min' => 1,
            'max' => 90,
            'type' => 'entier',
            'sensible' => false,
        ],

        'amphis.fuseau' => [
            'explication' => 'Fuseau horaire dans lequel on tape et on lit les heures d’amphi. Exemple : Europe/Paris. Une valeur inconnue est remplacée par Europe/Paris.',
            'defaut' => 'Europe/Paris',
            'type' => 'texte',
            'longueur_max' => 40,
            'sensible' => false,
        ],

        // --- Contestations ----------------------------------------------------

        'contestations.delai_jours' => [
            'explication' => 'Combien de jours après un buquage on peut encore le contester. Exemple : 60 = jusqu’à deux mois après.',
            'defaut' => 60,
            'min' => 1,
            'max' => 365,
            'type' => 'entier',
            'sensible' => false,
        ],

        'contestations.delai_reponse_jours' => [
            'explication' => 'Délai de réponse du trésorier à une contestation, en jours. Passé ce délai, la contestation est signalée « en retard ». Exemple : 7.',
            'defaut' => 7,
            'min' => 1,
            'max' => 60,
            'type' => 'entier',
            'sensible' => false,
        ],

        // --- Sondages ---------------------------------------------------------

        'sondages.choix_max' => [
            'explication' => 'Nombre maximum de choix de réponse dans un sondage. Exemple : 10.',
            'defaut' => 10,
            'min' => 2,
            'max' => 30,
            'type' => 'entier',
            'sensible' => false,
        ],

        'sondages.blocage_avant_cloture_minutes' => [
            'explication' => 'Sondage obligatoire : ceux qui n’ont pas voté ne peuvent plus consommer ce nombre de minutes avant la clôture (et après). 0 = seulement à la clôture. Exemple : 30.',
            'defaut' => 30,
            'min' => 0,
            'max' => 10080,
            'type' => 'entier',
            'sensible' => false,
        ],

        'sondages.conservation_mois' => [
            'explication' => 'Combien de mois après sa clôture on garde « qui a voté » (et, pour un vote public, qui a voté quoi). Ensuite seuls les totaux restent, et le sondage ne bloque plus personne. Exemple : 24 = deux ans.',
            'defaut' => 24,
            'min' => 3,
            'max' => 120,
            'type' => 'entier',
            'sensible' => false,
        ],

        // --- Annonces ---------------------------------------------------------

        'annonces.images_max' => [
            'explication' => 'Nombre maximum d’images dans une annonce (elles défilent en carrousel). Exemple : 6.',
            'defaut' => 6,
            'min' => 1,
            'max' => 12,
            'type' => 'entier',
            'sensible' => false,
        ],

        'biaude.apparences_max' => [
            'explication' => 'Nombre d’apparences de biaude en 3D qu’un PG peut garder sur son compte. Exemple : 20.',
            'defaut' => 20,
            'min' => 1,
            'max' => 100,
            'type' => 'entier',
            'sensible' => false,
        ],

        'biaude.liens_max' => [
            'explication' => 'Nombre de liens (copies figées de sa biaude en 3D, à montrer aux autres PG) qu’un PG peut garder. Exemple : 10.',
            'defaut' => 10,
            'min' => 1,
            'max' => 50,
            'type' => 'entier',
            'sensible' => false,
        ],

        'biaude.taille_max_mo' => [
            'explication' => 'Poids maximum d’une image de biaude enregistrée sur le compte, en Mo (elle est ensuite recompressée). Exemple : 8.',
            'defaut' => 8,
            'min' => 1,
            'max' => 20,
            'type' => 'entier',
            'sensible' => false,
        ],

        'biaude.images_max' => [
            'explication' => 'Nombre d’images dans une apparence de biaude enregistrée (zados, col, poches, zones grises, patchs, galons, manches…). PHP refuse plus de 20 fichiers par envoi (max_file_uploads). Exemple : 20.',
            'defaut' => 20,
            'min' => 3,
            'max' => 20,
            'type' => 'entier',
            'sensible' => false,
        ],

        'biaude.patchs_max' => [
            'explication' => 'Nombre de patchs et de pins qu’un PG peut poser sur sa biaude en 3D. Exemple : 10.',
            'defaut' => 10,
            'min' => 1,
            'max' => 20,
            'type' => 'entier',
            'sensible' => false,
        ],

        'biaude.galons_max' => [
            'explication' => 'Nombre de galons (petites bandes le long des coutures) qu’un PG peut coudre sur sa biaude en 3D. Exemple : 10.',
            'defaut' => 10,
            'min' => 1,
            'max' => 20,
            'type' => 'entier',
            'sensible' => false,
        ],

        'biaude.tranches_max' => [
            'explication' => 'Nombre de tranches (couleur ou image) dans une manche de la biaude en 3D. Exemple : 6.',
            'defaut' => 6,
            'min' => 1,
            'max' => 12,
            'type' => 'entier',
            'sensible' => false,
        ],

        'biaude.posees_max' => [
            'explication' => 'Nombre d’images qu’un PG peut poser sur une manche dépliée de sa biaude en 3D. Exemple : 6.',
            'defaut' => 6,
            'min' => 1,
            'max' => 12,
            'type' => 'entier',
            'sensible' => false,
        ],

        'biaude.fichier_max_mo' => [
            'explication' => 'Poids maximum d’un fichier déposé pour la biaude en 3D (modèle, images d’exemple, polices), en Mo. Au-delà de 12 Mo, il faut aussi monter les limites de PHP et du serveur web. Exemple : 10.',
            'defaut' => 10,
            'min' => 1,
            'max' => 12,
            'type' => 'entier',
            'sensible' => false,
        ],

        'annonces.taille_max_mo' => [
            'explication' => 'Poids maximum d’une image envoyée, en Mo (elle est ensuite recompressée et réduite). Exemple : 8 = une photo de téléphone passe.',
            'defaut' => 8,
            'min' => 1,
            'max' => 20,
            'type' => 'entier',
            'sensible' => false,
        ],

        'annonces.largeur_max_px' => [
            'explication' => 'Largeur maximale d’une image affichée, en pixels : une image plus large est réduite à l’envoi. Exemple : 1600 = net sur un grand écran, léger sur téléphone.',
            'defaut' => 1600,
            'min' => 800,
            'max' => 3000,
            'type' => 'entier',
            'sensible' => false,
        ],

        'annonces.conservation_mois' => [
            'explication' => 'Combien de mois après la fin (ou le retrait) d’une annonce importante on garde « qui a cliqué J’ai lu ». Ensuite c’est effacé ; l’annonce reste. Exemple : 12 = un an.',
            'defaut' => 12,
            'min' => 1,
            'max' => 60,
            'type' => 'entier',
            'sensible' => false,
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

        // --- Alcoolémie prévisionnelle (§ 2.7, modèle de l'ancien mytbk) ------------

        'alcoolemie.actif' => [
            'explication' => '1 = la caisse affiche l’alcoolémie estimée et alerte au seuil. 0 = tout est coupé.',
            'defaut' => 1,
            'min' => 0,
            'max' => 1,
            'type' => 'entier',
            'sensible' => true,
        ],

        'alcoolemie.blocage_auto' => [
            'explication' => '1 = la caisse refuse l’alcool quand le taux estimé après service dépasse le seuil. 0 = elle alerte seulement, le serveur décide (et peut « zocker » l’alcool jusqu’à la fin de la soirée).',
            'defaut' => 0,
            'min' => 0,
            'max' => 1,
            'type' => 'entier',
            'sensible' => true,
        ],

        'alcoolemie.seuil_cg_par_l' => [
            'explication' => 'Seuil d’alerte, en centigrammes d’alcool par litre de sang. Exemple : 100 = 1,00 g/L.',
            'defaut' => 100,
            'min' => 20,
            'max' => 300,
            'type' => 'entier',
            'sensible' => true,
        ],

        'alcoolemie.seuil_conduite_cg_par_l' => [
            'explication' => 'Seuil légal de conduite, en cg/L, pour afficher « conduite possible dans… ». Exemple : 50 = 0,50 g/L.',
            'defaut' => 50,
            'min' => 10,
            'max' => 100,
            'type' => 'entier',
            'sensible' => false,
        ],

        'alcoolemie.elimination_cg_par_l_heure' => [
            'explication' => 'Alcool éliminé par le corps, en cg/L par heure. Exemple : 15 = 0,15 g/L par heure.',
            'defaut' => 15,
            'min' => 5,
            'max' => 40,
            'type' => 'entier',
            'sensible' => true,
        ],

        'alcoolemie.coeff_homme_milliemes' => [
            'explication' => 'Coefficient de diffusion (Widmark) d’un homme, en millièmes. Exemple : 680 = 0,68.',
            'defaut' => 680,
            'min' => 400,
            'max' => 900,
            'type' => 'entier',
            'sensible' => true,
        ],

        'alcoolemie.coeff_femme_milliemes' => [
            'explication' => 'Coefficient de diffusion (Widmark) d’une femme, en millièmes. Exemple : 550 = 0,55.',
            'defaut' => 550,
            'min' => 400,
            'max' => 900,
            'type' => 'entier',
            'sensible' => true,
        ],

        'alcoolemie.coeff_neutre_milliemes' => [
            'explication' => 'Coefficient utilisé quand le sexe n’est pas renseigné, en millièmes. Exemple : 641 = 0,641.',
            'defaut' => 641,
            'min' => 400,
            'max' => 900,
            'type' => 'entier',
            'sensible' => true,
        ],

        'alcoolemie.poids_defaut_kg' => [
            'explication' => 'Poids utilisé quand le PG n’a pas renseigné le sien, en kg. Exemple : 70.',
            'defaut' => 70,
            'min' => 40,
            'max' => 150,
            'type' => 'entier',
            'sensible' => true,
        ],

        'alcoolemie.absorption_delai_minutes' => [
            'explication' => 'Minutes avant que l’alcool d’une boisson commence à passer dans le sang. Exemple : 10.',
            'defaut' => 10,
            'min' => 0,
            'max' => 60,
            'type' => 'entier',
            'sensible' => false,
        ],

        'alcoolemie.absorption_vitesse_milliemes' => [
            'explication' => 'Vitesse d’absorption, en millièmes par minute. Plus c’est grand, plus l’alcool passe vite. Exemple : 60 = 0,060.',
            'defaut' => 60,
            'min' => 10,
            'max' => 300,
            'type' => 'entier',
            'sensible' => false,
        ],

        'alcoolemie.elimination_attente_minutes' => [
            'explication' => 'Au début d’une série de boissons, minutes (après l’absorption) avant que le corps élimine. Exemple : 20.',
            'defaut' => 20,
            'min' => 0,
            'max' => 60,
            'type' => 'entier',
            'sensible' => false,
        ],

        'alcoolemie.elimination_rampe_minutes' => [
            'explication' => 'Minutes pour atteindre l’élimination normale après l’attente. Exemple : 20.',
            'defaut' => 20,
            'min' => 1,
            'max' => 60,
            'type' => 'entier',
            'sensible' => false,
        ],

        'alcoolemie.historique_heures' => [
            'explication' => 'Les buquages d’alcool plus vieux que ce nombre d’heures sont ignorés. Exemple : 12.',
            'defaut' => 12,
            'min' => 2,
            'max' => 48,
            'type' => 'entier',
            'sensible' => false,
        ],

        'alcoolemie.fin_de_soiree_heure' => [
            'explication' => 'Heure (0 à 23) à laquelle finit la soirée : le « zockage » de l’alcool dure jusque-là. Exemple : 6 = jusqu’à 6 h du matin.',
            'defaut' => 6,
            'min' => 0,
            'max' => 23,
            'type' => 'entier',
            'sensible' => false,
        ],

        'alcoolemie.poids_min_kg' => [
            'explication' => 'Poids minimum accepté quand un PG renseigne le sien, en kg. Exemple : 30.',
            'defaut' => 30,
            'min' => 20,
            'max' => 60,
            'type' => 'entier',
            'sensible' => false,
        ],

        'alcoolemie.poids_max_kg' => [
            'explication' => 'Poids maximum accepté, en kg. Exemple : 250.',
            'defaut' => 250,
            'min' => 100,
            'max' => 400,
            'type' => 'entier',
            'sensible' => false,
        ],

        'alcoolemie.profil_delai_jours' => [
            'explication' => 'Délai minimum entre deux changements de poids ou de sexe par un PG, en jours. Exemple : 7 = une fois par semaine.',
            'defaut' => 7,
            'min' => 1,
            'max' => 60,
            'type' => 'entier',
            'sensible' => true,
        ],

        'alcoolemie.poids_variation_max_kg' => [
            'explication' => 'Écart maximum de poids entre deux changements, en kg. Exemple : 10.',
            'defaut' => 10,
            'min' => 1,
            'max' => 50,
            'type' => 'entier',
            'sensible' => true,
        ],

        // --- Mode service -------------------------------------------------

        // --- Accueil PG -----------------------------------------------------

        'propositions.max_par_jour' => [
            'explication' => '« Proposer une amélioration » : nombre maximum de propositions qu’un PG peut envoyer en 24 h. Exemple : 5.',
            'defaut' => 5,
            'min' => 1,
            'max' => 50,
            'type' => 'entier',
            'sensible' => false,
        ],

        'annuaire.tbk_en_premier' => [
            'explication' => 'Tabagn’s montré en premier dans les recherches de PG et dans l’annuaire, tel qu’écrit sur les comptes PG. Exemple : Cl. Vide = aucun.',
            'defaut' => 'Cl',
            'type' => 'texte',
            'sensible' => false,
        ],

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

        // --- Modules du site (allumer ou éteindre une fonction) -----------------------

        'modules.sondages' => [
            'explication' => '1 = Sondages actif : les sondages (liste, vote, gestion). Éteint, le vote obligatoire ne bloque plus la conso. 0 = éteint : disparaît du menu et des outils, les pages répondent « introuvable ». Rien n’est supprimé, on peut le rallumer.',
            'defaut' => 1,
            'min' => 0,
            'max' => 1,
            'type' => 'entier',
            'sensible' => true,
        ],

        'modules.amphis' => [
            'explication' => '1 = Réservation d’amphi actif : la réservation d’amphi (calendrier, mes réservations, gestion). 0 = éteint : disparaît du menu et des outils, les pages répondent « introuvable ». Rien n’est supprimé, on peut le rallumer.',
            'defaut' => 1,
            'min' => 0,
            'max' => 1,
            'type' => 'entier',
            'sensible' => true,
        ],

        'modules.commandes' => [
            'explication' => '1 = Commandes (service burger) actif : le service burger à tickets (prise de commande, cuisine, suivi, écran public). 0 = éteint : disparaît du menu et des outils, les pages répondent « introuvable ». Rien n’est supprimé, on peut le rallumer.',
            'defaut' => 1,
            'min' => 0,
            'max' => 1,
            'type' => 'entier',
            'sensible' => true,
        ],

        'modules.micromarche' => [
            'explication' => '1 = Micromarché actif : le micromarché en libre-service (achats et suivi). Pour une simple pause (inventaire), utilise plutôt « micromarche.ouvert ». 0 = éteint : disparaît du menu et des outils, les pages répondent « introuvable ». Rien n’est supprimé, on peut le rallumer.',
            'defaut' => 1,
            'min' => 0,
            'max' => 1,
            'type' => 'entier',
            'sensible' => true,
        ],

        'modules.zagrisoscope' => [
            'explication' => '1 = Zagrisoscope actif : la page (depuis Ressources) des biaudes en 3D que les PG acceptent de montrer. 0 = éteint : disparaît de Ressources et de « Ma Biaude », les pages répondent « introuvable ». Rien n’est supprimé, on peut le rallumer.',
            'defaut' => 1,
            'min' => 0,
            'max' => 1,
            'type' => 'entier',
            'sensible' => true,
        ],

        'modules.envois' => [
            'explication' => '1 = Envois entre PG actif : un PG peut envoyer de l’argent à un autre PG, sur le même compte (Asso vers Asso, MP vers MP), jamais en négatif. 0 = éteint : disparaît du menu et de l’accueil, les pages répondent « introuvable ». Rien n’est supprimé, on peut le rallumer.',
            'defaut' => 1,
            'min' => 0,
            'max' => 1,
            'type' => 'entier',
            'sensible' => true,
        ],

        'modules.boutique' => [
            'explication' => '1 = E-boutique active : les PG qui ont le droit d’acheter commandent au pian’s qui tient l’e-boutique (le C-vis), qui prépare et livre. 0 = éteinte : disparaît du menu, de l’accueil et des outils, les pages répondent « introuvable ». Rien n’est supprimé, on peut la rallumer.',
            'defaut' => 1,
            'min' => 0,
            'max' => 1,
            'type' => 'entier',
            'sensible' => true,
        ],

        'modules.wifi' => [
            'explication' => '1 = « Mon Wi-Fi » actif : un PG associe son compte Wi-Fi IRESAM, voit l’état de son accès, ses appareils et les chiffres du réseau. 0 = éteint (défaut) : disparaît du menu, la page répond « introuvable ». Demande la passerelle RADIUS dans le .env du serveur (voir le guide « brancher-le-wifi »).',
            'defaut' => 0,
            'min' => 0,
            'max' => 1,
            'type' => 'entier',
            'sensible' => true,
        ],

        'boutique.ouverte_a_tous' => [
            'explication' => '1 = tout PG connecté peut acheter à l’e-boutique. 0 = il faut la permission « Acheter à l’e-boutique », donnée par un rôle.',
            'defaut' => 1,
            'min' => 0,
            'max' => 1,
            'type' => 'entier',
            'sensible' => true,
        ],

        'boutique.montant_max_centimes' => [
            'explication' => 'Montant maximum d’une commande de l’e-boutique, en euros. Au-delà, la commande est refusée (faute de frappe, ou achat à faire autrement).',
            'defaut' => 20000,
            'min' => 100,
            'max' => 200000,
            'type' => 'centimes',
            'sensible' => true,
        ],

        // --- Micromarché (libre-service sur le téléphone, § 5 ter) --------------------

        'micromarche.ouvert' => [
            'explication' => '1 = le micromarché accepte les achats. 0 = fermé : l’écran le dit et aucun achat ne passe (pour un inventaire, par exemple).',
            'defaut' => 1,
            'min' => 0,
            'max' => 1,
            'type' => 'entier',
            'sensible' => true,
        ],

        'micromarche.plafond_achat_centimes' => [
            'explication' => 'Montant maximum d’un seul achat au micromarché, en centimes. Limite les dégâts d’un téléphone prêté ou d’une faute de frappe. Exemple : 2000 = 20,00 €.',
            'defaut' => 2000,
            'min' => 100,
            'max' => 20000,
            'type' => 'centimes',
            'sensible' => true,
        ],

        'micromarche.plafond_jour_centimes' => [
            'explication' => 'Montant maximum que chaque PG peut acheter au micromarché en une journée, en centimes (achats annulés non comptés). Exemple : 4000 = 40,00 €.',
            'defaut' => 4000,
            'min' => 100,
            'max' => 50000,
            'type' => 'centimes',
            'sensible' => true,
        ],

        'micromarche.annulation_secondes' => [
            'explication' => 'Après un achat, le PG l’annule d’un appui pendant ce délai, en secondes (bouton « Annuler » sous le ticket). Ensuite, il passe par la contestation. Exemple : 10.',
            'defaut' => 10,
            'min' => 3,
            'max' => 60,
            'type' => 'entier',
            'sensible' => true,
        ],

        'micromarche.ecart_alerte_pourcent' => [
            'explication' => 'Si les articles manquants d’un inventaire dépassent ce pourcentage de ce qui s’est vendu depuis le précédent, l’écran de suivi le signale : il manque plus que prévu (oublis ou vols). Exemple : 10.',
            'defaut' => 10,
            'min' => 1,
            'max' => 100,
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

        'tuysse.lien' => [
            'explication' => 'Adresse du site Tuysse, affichée sur la page Tuysse (commence par https://). Vide = pas de lien.',
            'defaut' => 'https://tuysse.iresam.net',
            'type' => 'texte',
            'facultatif' => true,
            'longueur_max' => 200,
            'sensible' => false,
        ],

        'tuysse.mot_de_passe' => [
            'explication' => 'Mot de passe partagé de la Tuysse, montré aux PG qui ont le droit de voir la page. Vide = rien n’est affiché.',
            'defaut' => null,
            'type' => 'texte',
            'facultatif' => true,
            'longueur_max' => 80,
            'sensible' => false,
            'secret' => true,
        ],

        'tuysse.contact' => [
            'explication' => 'Comment envoyer ses documents (mail, WhatsApp…), affiché sur la page Tuysse. Exemple : WhatsApp à Prénom Nom, 06 00 00 00 00. Vide = rien.',
            'defaut' => null,
            'type' => 'texte',
            'facultatif' => true,
            'longueur_max' => 200,
            'sensible' => false,
        ],

        'tuysse.lien_drive' => [
            'explication' => 'Adresse du drive où déposer les documents de la Tuysse (https://…). Vide = pas de lien.',
            'defaut' => null,
            'type' => 'texte',
            'facultatif' => true,
            'longueur_max' => 200,
            'sensible' => false,
        ],

        'qveur.lien' => [
            'explication' => 'Adresse du Qveur (https://…). Vide = pas de lien.',
            'defaut' => 'https://qveur.iresam.net',
            'type' => 'texte',
            'facultatif' => true,
            'longueur_max' => 200,
            'sensible' => false,
        ],

        'qveur.mot_de_passe' => [
            'explication' => 'Mot de passe partagé du Qveur. Vide = rien n’est affiché.',
            'defaut' => null,
            'type' => 'texte',
            'facultatif' => true,
            'longueur_max' => 80,
            'sensible' => false,
            'secret' => true,
        ],

        'qveur.lien_cloud' => [
            'explication' => 'Adresse du Cloud I-Resam (https://…). Vide = pas de lien.',
            'defaut' => 'https://cloud.iresam.net',
            'type' => 'texte',
            'facultatif' => true,
            'longueur_max' => 200,
            'sensible' => false,
        ],

        'qveur.lien_films' => [
            'explication' => 'Adresse de I-Resam Films (https://…). Vide = pas de lien.',
            'defaut' => 'https://films.iresam.net',
            'type' => 'texte',
            'facultatif' => true,
            'longueur_max' => 200,
            'sensible' => false,
        ],

        'qveur.films_identifiant' => [
            'explication' => 'Identifiant de I-Resam Films. Vide = rien n’est affiché.',
            'defaut' => null,
            'type' => 'texte',
            'facultatif' => true,
            'longueur_max' => 80,
            'sensible' => false,
        ],

        'usage.actif' => [
            'explication' => '1 = on compte, sans savoir qui, les pages ouvertes et les clics sur le menu et les raccourcis (écran « Usage du site »). 0 = plus rien n’est compté. Aucun nom, aucune IP : pas de bandeau cookies.',
            'defaut' => 1,
            'min' => 0,
            'max' => 1,
            'type' => 'entier',
            'sensible' => false,
        ],

        'usage.conservation_jours' => [
            'explication' => 'Les compteurs d’usage plus vieux que ce nombre de jours sont effacés. Exemple : 400 (un peu plus d’une année, pour comparer d’une année à l’autre).',
            'defaut' => 400,
            'min' => 30,
            'max' => 800,
            'type' => 'entier',
            'sensible' => false,
        ],

        'qveur.films_mot_de_passe' => [
            'explication' => 'Mot de passe de I-Resam Films. Vide = rien n’est affiché.',
            'defaut' => null,
            'type' => 'texte',
            'facultatif' => true,
            'longueur_max' => 80,
            'sensible' => false,
            'secret' => true,
        ],

    ],

];
