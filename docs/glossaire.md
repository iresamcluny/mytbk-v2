# Glossaire

Le vocabulaire de l'asso, utilisé tel quel dans le code (noms de classes,
de tables, de variables). Utile aux humains comme aux IA.

| Mot | Sens | Dans le code |
|---|---|---|
| **PG** | Une personne (élève, ancien, invité). Aussi son compte MyTBK. | `Pg`, table `pg` |
| **Buque** | Le surnom d'un PG. | `pg.buque` |
| **Fam's** | Le numéro de famille d'un PG (ex. 92, 12-45). La 156 s'affiche en police Kremlin. | `pg.fams`, `Fams156` |
| **Mon Wi-Fi** | La page où un PG voit son accès Wi-Fi IRESAM, ses appareils et les chiffres du réseau. | domaine `Wifi` |
| **Sal'ss** | « Salut ». L'accueil salue le PG avec sa buque et sa fam's (son prénom s'il n'a pas de buque). | `Pg::buqueEtFams()` |
| **Prom's / promo** | La promotion (ex. 225). | `pg.promo`, groupes de type promo |
| **Tabagn's (TBK)** | Le campus (ex. Cl pour Cluny). KIN et Ai sont le même campus : on écrit Ai. | `pg.tbk` |
| **Pian's** | Un bar ou un service : bb, foy's, zapointe, C-vis, micromarché, MP… Avant, c'était aussi un compte de connexion ; maintenant c'est un rôle. | `Pians`, table `pians` |
| **Caisse** | Un PC dans un local, en mode kiosque, lié à la machine. | `Caisse` |
| **Buquer / buquage** | Débiter un compte PG pour une conso (ou un article, une cotisation…). | `Buqueur::buquer`, mouvement `TypeMouvement::Conso` et son détail `buquage_lignes` |
| **Conso** | Ce qu'un bar vend : une tuile de la caisse (bière, café, impression…). | `Produit`, table `produits` |
| **Groupe de tuiles** | Un rayon de la caisse d'un bar (Bières, puis Blondes, Blanches…), sur deux niveaux. | `GroupeProduits` |
| **Comme d'habitude** | Remettre dans le panier le dernier buquage du client à ce bar. | `Suggestions::commeDHabitude` |
| **Annulation encadrée** | Annuler un buquage après les 10 premières secondes : avec un motif, par le serveur (15 min) ou un zident. | `Buqueur::annuler` |
| **Commande / ticket** | Une commande du service burger : un numéro court (B-042), payée par un buquage, à retirer au comptoir. Elle avance de « à faire » à « retirée ». | `Commande`, `Commandes`, table `commandes` |
| **Option** | Un choix ajouté à une conso d'un service de commandes (« sans oignon », « + bacon »), avec un supplément éventuel. | `OptionCommande` |
| **Écran cuisine** | Les tickets d'un service en colonnes (à faire, en préparation, prête, retirée), qu'on fait avancer d'un appui. | permission `Cuisine` |
| **Bilan du service** | Le résumé d'une journée du service burger : tickets, encaissé, ventes, annulations, attente. | `Commandes::bilan` |
| **Rupture** | Une conso ou une option épuisée : elle disparaît de la prise de commande. | `commande_ruptures`, `commande_options.en_rupture` |
| **Appro** | Créditer un compte (recharge). | `TypeMouvement::RechargeCb`, `ApproEspeces` |
| **Negat'ss** | Un PG dont le solde est négatif. | solde < 0 dans `soldes` |
| **ZK** | Argot de l'école pour un compte **bloqué**. Gardé dans l'interface. Le compte 1 (Asso) et le compte 2 (MP) se bloquent séparément. | `Pg::estZk($entite)`, colonnes `pg.zk_asso` et `pg.zk_mp` |
| **Rechargement à l'ancienne** | Un compte crédité par une personne qui a encaissé du liquide, un chèque, un virement ou une CB (harpag's), par opposition au rechargement en ligne (HelloAsso) qui crédite seul. Le compte MP ne se recharge qu'en liquide. | `Rechargements`, permission `RechargerALAncienne` |
| **Rechargement en ligne** | Le PG paie chez HelloAsso (depuis son compte, ou un QR code affiché par la caisse) ; son compte Asso est crédité une fois le paiement relu chez HelloAsso. | `RechargementsEnLigne`, `HelloAsso` |
| **Client de passage** | Compte technique (Asso, archivé, sans connexion) qui reçoit le paiement HelloAsso de quelqu'un sans compte, puis est buqué aussitôt : son solde reste à zéro. | `ClientDePassage` |
| **Blocage de 3 h** | Un compte encore négatif à l'heure de coupure (réglage, 3 h par défaut) passe ZK ; il est levé dès qu'il n'est plus négatif. Asso et MP sont indépendants. Le négatif dure une soirée au plus. Le réglage `argent.blocage_negatss_des_le` repousse le premier blocage à un jour donné. | `BlocageNegatss`, réglage `argent.heure_blocage_negatss` |
| **Envoi (entre PG)** | Un PG envoie de l'argent à un autre, sur le même compte (Asso vers Asso, MP vers MP), jamais en négatif, confirmé par son mot de passe. Seul le trésorier l'annule. | `EnvoisEntrePg`, `Journal::envoyer`, table `envois` |
| **Mode absence** | Le PG bloque lui-même les débits (consos, envois) de son compte 1 ou de son compte 2, séparément, et les débloque lui-même. Le compte reste actif : ce n'est pas un ZK. | `Journal::changerModeAbsence`, colonne `soldes.absence_depuis` |
| **Zident** | Le responsable d'un bar. | un niveau de rôle |
| **Motiv'ss** | Les serveurs d'un bar, sans être zident. | un niveau de rôle |
| **Chef²** | Le responsable d'un rôle, qui gère ses membres et ses niveaux. | niveau avec `est_chef` |
| **Harpag's** | Ceux qui buquent les listes (cotisations, événements) et suivent les negat'ss, par série (HA, HMP). | rôle avec `ValiderListesHarpags`, lié à une entité |
| **Suivi des bars** | L'espace des harpag's : ventes, stocks et encours (valeur du stock) de tous les bars de leur entité (Asso ou MP), en lecture seule, avec exports. | `SuiviDesBars`, permission `SuivreLesBars` |
| **Encours** | Le montant du stock d'un bar, ou de tous les bars d'une entité, au prix d'achat moyen. | `SuiviDesBars::situation`, `parBar` (`stockCentimes`) |
| **Buquer pour un service** | Un harpag's débite des PG au nom d'un service (C-vis, bb, gala…) : la recette compte pour le service, le PG voit « Harpag's (C-vis) : Pull taille M ». | `BuquagesDeService`, `TypeMouvement::BuquageService`, canal `Harpags` |
| **Buquage libre** | Un trésorier débite (ou crédite) un PG d'un montant libre, avec une description vue par le PG et un motif obligatoire, sur le compte de l'entité de son rôle. Annulable par contre-écriture, avec un motif. | `BuquagesLibres`, `TypeMouvement::BuquageLibre`, canal `Tresorerie`, permission `BuquageLibre` |
| **Liste de buquage** | Une liste préparée par un bar (description, montant par unité, PG et quantités) que les harpag's de l'entité valident : tout ou rien, annulable d'un bloc. | `ListeBuquage`, `ListesDeBuquage` |
| **Lot** | Un import CSV de buquages : fichier conservé, annulable d'un bloc. | `LotBuquage`, `mouvements.lot_id` |
| **I-Resam** | L'asso informatique, qui administre le site. Ses membres sont **admins iresam**. | rôle `iresam`, `Permission::AdminIresam` |
| **Entité** | Une comptabilité séparée : **Asso** (compte 1) ou **MP** (compte 2). | `Entite::Asso`, `Entite::Mp` |
| **Compte 1 / compte Asso** | Le compte rechargé par carte (HelloAsso, SumUp). | base principale |
| **Compte 2 / compte MP** | Le compte en liquide du service MP, purgé chaque année. | base `mytbk_mp` |
| **Contre-écriture** | Annuler un mouvement en ajoutant le mouvement inverse, sans toucher l'original. | `Journal::annuler` |
| **Report à nouveau** | Une ligne unique qui reprend un solde (après la purge du compte 2, ou à la migration). | `TypeMouvement::ReportANouveau` |
| **Ancien buquage** | Une ligne de l'ancien Buqueur, gardée pour l'historique et les totaux consommés. Elle ne change aucun solde. | `AncienBuquage`, table `anciens_buquages` |
| **Rôle tous les bars** | Rôle sans bar qui ouvre n'importe quel bar en mode service, un bouton par bar. | `Permission::TousLesBars`, `ModeService::bar` |
| **Mode PG / mode service** | Mode PG : son compte. Mode service : les outils d'un de ses rôles. Un rôle sans outil (accès côté PG seulement, ou aucun droit) n'a pas de mode service. | `ModeService` |
| **PIN serveur** | Code de 3 chiffres par défaut (3 à 6, réglage `pin.longueur`) tapé en caisse pour dire qui a servi. | `PinServeur` |
| **Article de stock** | Ce qu'on compte sur l'étagère (une bouteille, un fût, un paquet). Une conso en consomme un ou plusieurs à chaque vente. | `ArticleStock`, `produit_articles` |
| **Conditionnement** | Comment un article arrive : à l'unité, pack de 6, caisse de 24. Chacun a son code-barres. | `Conditionnement` |
| **Bon de réception** | Une livraison reçue : fournisseur, date, prix d'achat, lignes. | `BonReception` |
| **Inventaire** | Le comptage du stock réel ; les écarts avec le stock théorique sont enregistrés. | `Inventaire`, `Stock::inventorier` |
| **Groupe de prix (palier)** | Un prix commun à plusieurs consos (zapointe) : on change le palier, elles suivent. | `GroupePrix` |
| **Liste de courses** | Les articles au seuil d'alerte, avec la quantité à racheter. | `Stock::listeDeCourses` |
| **Exance** | Le compte à rebours jusqu'à l'exance 0 (date réglée par l'admin). Chaque jour, le compteur vaut le nombre de jours restants, et on fête l'exance des PG des deux dernières prom's du tabagn's dont la fam's (le premier numéro si elle est double) vaut ce compteur. | `CalendrierExances`, réglages `exances.*` |
| **Anonymiser** | Effacer l'identité d'un PG (nom, mail, buque…) en gardant ses mouvements, sans nom. C'est notre façon d'« effacer » un compte. Jamais automatique. | `DonneesPersonnelles::anonymiser` |
| **Justificatif** | Ticket de caisse, facture ou bon de commande (photo ou PDF) joint à une entrée de stock, avec son total TTC. Les harpag's le marquent vérifié ou à refaire. | `Justificatif`, `Justificatifs` |
| **Ticket perdu** | Exception : on déclare la pièce perdue avec un motif, au lieu de la joindre. | `justificatifs.ticket_perdu` |
| **Carte bleue de l'asso** | La carte bancaire de l'asso, prêtée à un harpag's pour ses achats. Chaque dépense est déclarée avec son ticket, puis rapprochée du relevé bancaire. | `CarteBleue`, `DepenseCb` |
| **Rapprochement** | Mettre en face un débit du relevé bancaire et la dépense déclarée qui lui correspond (même montant, date proche). | `CarteBleue::rapprocher` |
| **Budget (carte bleue)** | Enveloppe prévue pour un service ou un projet, à laquelle on rattache des dépenses. | `BudgetCb` |
| **Contestation** | Demande de vérifier un buquage, faite par le PG (ou le zident du service pour un buquage de harpag's). Le trésorier de l'entité répond sous 7 jours ; si c'est accepté, le buquage est annulé par contre-écriture. | `Contestation`, `Contestations` |
| **Charte** | Règles du site que chaque PG accepte à sa première connexion et à chaque nouvelle version. | `Charte` |
| **Sans alcool** | Compte qui ne peut pas prendre de produit alcoolisé. Le PG se l'impose pour une durée choisie, avec ou sans personne de confiance ; un rôle avec la permission « Mettre un PG en sans alcool » peut aussi l'imposer. | `SansAlcool`, colonne `pg.avec_alcool` |
| **Zockage (alcool)** | Le serveur bloque d'un clic l'alcool d'un client jusqu'à la fin de la soirée, quand son alcoolémie estimée dépasse le seuil. Il peut l'annuler ; le client ne le peut pas. | `SansAlcool::zocker` |
| **Alcoolémie estimée** | Taux d'alcool calculé à la caisse à partir des buquages des dernières heures, du poids et du sexe (facultatifs). Une estimation, jamais enregistrée. | `Alcoolemie`, `ModeleAlcoolemie` |
| **Personne de confiance** | PG désigné pour lever un « sans alcool » avant la fin de sa durée. Les admins iresam le peuvent toujours ; personne ne lève le sien. | `pg.personne_confiance_id` |
| **Percussion** | Mettre un fût en perce sur une tireuse : le fût sort du stock (les pintes, elles, ne consomment rien). | `Stock::percuter`, `TypeMouvementStock::Percussion` |
| **Fût en perce** | Le fût en cours de service sur une tireuse. La caisse montre ce qu'il en reste (litres), calculé d'après les pressions et pintes vendues. | `Futs`, `articles_stock.fut_volume_cl`, `produits.fut_article_id` |
| **Micromarché** | Marché en libre-service : le PG scanne ses articles avec la caméra de son téléphone et achète sur son compte, sans serveur. Plafonds par achat et par jour, annulation d'un appui pendant quelques secondes. | `Micromarche`, `pians.libre_service`, canal `micromarche` |
| **E-boutique du C-vis** | Boutique en ligne du pian's C-vis : catalogue (nom, prix, image, stock), commande payée tout de suite par un buquage, livraison plus tard avec une date estimée et un lieu. Un article à 0 de stock est invisible des acheteurs. Acheter = permission `AcheterALaBoutique` (donnée par un rôle) ; gérer = `GererBoutique` sur le rôle du C-vis. | `Boutique`, `pians.boutique`, module `boutique` |
| **Code imprimé (MMK-n)** | Code-barres d'un article du micromarché qui n'a pas de code-barres (fruits, vrac, fait maison), à imprimer et afficher sur place. | `CodeBarres128`, `Micromarche::codeInterne` |
| **Écart d'inventaire** | Différence entre le stock compté et le stock théorique. Au micromarché, c'est ce qui n'a pas été scanné (oublis ou vols), suivi dans le temps. | `EcartsInventaire` |
| **Amphi (réservation)** | Salle que les PG réservent par créneaux pour présenter quelque chose. Elle a un rôle gestionnaire. | `Amphi`, `Amphis` |
| **Plage** | Moment pendant lequel un amphi est réservable, ouvert par son gestionnaire. En dehors, rien ne se réserve. | `PlageAmphi` |
| **Créneau** | Les 5 à 30 minutes qu'un PG prend dans une plage, avec un titre, une description et un PDF facultatif. États : en attente, confirmée, déplacée, annulée. | `ReservationAmphi`, `StatutReservation` |
| **Projection** | Page du PC de l'amphi : l'ordre de passage et le PDF de chaque présentation, l'un après l'autre. | `Livewire\Amphis\Projection` |
| **Sondage** | Question posée aux PG visés (tout le monde, des promos, un groupe ou un rôle). Un PG avec le droit « créer » le propose, un PG avec le droit « publier » le valide ou le refuse (avec une raison). Vote public (on voit qui a voté quoi) ou anonyme (aucun lien entre le PG et son bulletin). | `Sondages`, `Sondage` |
| **Annonce** | Texte avec des images (carrousel), publié par un admin ou par un rôle avec la permission « Publier des annonces ». **Normale** : sur l'accueil et dans « Annonces ». **Importante** : en plus, affichée à la connexion comme la charte, jusqu'à ce que le PG clique « J'ai lu » (une fois par PG). Dates de début et de fin facultatives ; brouillon, aperçu, retrait et remise en ligne. | `Annonces`, `Annonce` |
| **Vote obligatoire** | Sondage à voter avant la clôture : un peu avant (réglage, 30 min) et ensuite, un PG visé qui n'a pas voté ne peut plus consommer dans les locaux jusqu'à ce qu'il vote (un vote tardif le débloque mais ne compte pas). Celui qui publie doit l'accepter explicitement. | `Sondages::bloquantPour` |
| **Dispense (sondage)** | Un PG dispensé de voter (stage, mobilité…) par ceux qui publient : un sondage obligatoire ne le bloque pas. | `DispenseSondage` |
| **Repro** | Photocopies et impressions du zapointe. En caisse : format (A5, A4, A3), couleur ou N&B, recto ou recto-verso, puis quantité de feuilles ; options plastification, enveloppe, trombi. Prix d'une feuille fixés par le zident. | `Repro`, `TarifRepro` |
| **Appli installable** | MyTBK installé comme une appli (icône, plein écran) depuis le navigateur, sans store. | `public/manifest.json`, `public/sw.js` |
| **Notification poussée (push)** | Notification qui arrive sur le téléphone ou le PC du PG, sur chaque appareil où il l'a activée dans Mon compte. | `NotificationsPush`, table `push_subscriptions` |
| **Mesure d'usage** | Compteur anonyme des pages ouvertes, clics et choix de Mon accueil, pour savoir quoi mettre en avant. Jamais de personne dedans. | `Usage`, table `usage_compteurs` |
| **Biaude** | La blouse grise de travail d'un PG, qu'il décore. « Ma Biaude » (Ressources) permet de l'essayer avant de la coudre. | `Livewire\Biaude\Configurateur`, `FichiersBiaude`, `resources/js/biaude` |
| **Moutarde** | Rectangle jaune cousu en haut du dos de la biaude : la buque à gauche, la fam's à droite. | `tissus.js`, `geometrie.js` |
| **Zados** | Tissu peint cousu sur tout le dos de la biaude, sous la moutarde. | `tissus.js`, `geometrie.js` |
| **Col de prom's** | Bande décorée posée sur le col de la biaude, d'une pointe à l'autre. | `tissus.js`, `geometrie.js` |
| **Rallonge** | Bande de tissu cousue sous l'ourlet de la biaude, jusqu'aux pieds. | `tissus.js`, `geometrie.js` |
| **Fanal** (des **fanals**) | Épaulette noire en haut de chaque manche de la biaude, avec une image au choix. | `habits.js`, `coutures.js` |
| **Bout de manche** | Pièce noire autour de chaque poignet de la biaude, au choix. | `coutures.js` |
| **Bande** | La région d'où vient un PG (Matoüs, Gones…). Ses couleurs se portent sur les deux revers de la biaude, la première côté cœur. | `Bandes`, `habits.js` |
| **Blason** | L'écu de la région, cousu sur la poche haut gauche de la biaude, recouverte de noir. | `Blasons`, `blasons.js` |
| **Dépucelage** | Le haut du dos de la biaude, du col à la moutarde. Une des zones de « Remplir le gris », avec les côtés du dos, les **pectoraux** (haut du devant) et le devant bas. | `Zones`, `zones.js` |
| **Manche dépliée** | Le patron d'une manche de la biaude, à plat, pour y poser des images. | `patron.js`, `page-manches.js` |
| **Galon** | Petite bande (dentelle, ruban, drapeau…) cousue le long d'une couture de la biaude, souvent sous les fanals. Du fanal au col, on dit **épaulette**. | `Galons`, `galons.js`, `rubans.js` |
| **Patch**, **pin** | Écusson de tissu, ou badge en métal, posé n'importe où sur la biaude. | `patchs.js` |
| **Zagrisoscope** | La page où les PG qui le veulent montrent leur biaude en 3D, une par PG. On peut l'aimer, en comparer deux, s'en inspirer si l'auteur le permet. | `Livewire\Biaude\Zagrisoscope`, `PartagesBiaude` |
