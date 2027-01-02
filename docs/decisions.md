# Journal des décisions

« On a fait X parce que Y. » Ajoute une entrée à chaque décision qui
engage la suite. Les décisions de conception (29/11 au 08/12/2026) sont
dans le document de conception de l'I-Resam ; celles-ci concernent le code.

## 08/12/2026 — Socle

- **Laravel + MariaDB + Livewire** (validé le 02/12/2026) : PHP connu,
  hébergement simple, conventions fortes qui rangent le code au bon endroit,
  et l'IA connaît le cadre par cœur.
- **Point de départ : le « starter kit » Livewire officiel de Laravel**
  (connexion, mot de passe oublié, réglages), avec les composants Flux
  gratuits. L'inscription libre et la suppression de compte sont retirées :
  les comptes sont créés par les admins iresam, et on ne supprime jamais un
  compte qui a de l'historique.
- **Un seul type de compte : le PG.** Les anciens comptes « pian's » (table
  `users`) deviennent des rôles. Le modèle de connexion s'appelle `Pg`.
- **Code en français, rangé par domaine** dans `app/Domaines/<Domaine>`
  (§ 10.1), plutôt que dans `app/Models` comme par défaut dans Laravel.
- **Base séparée pour le compte 2 (MP)** (connexion `mp`), pour que la
  purge annuelle s'applique aussi aux sauvegardes (§ 3.7). Les deux journaux
  ont exactement le même schéma (`SchemaJournal`).
- **Permissions définies dans le code** (enum `Permission`), attribuées aux
  niveaux de rôle dans la base. Ajouter une permission demande donc une PR,
  ce qui est voulu : c'est le code qui la vérifie.
- **Compte caisse = jeton machine** dans un cookie, obtenu avec un code à
  usage unique. Pas de mot de passe de caisse : il ne pourrait que circuler.
- **PIN serveur : HMAC-SHA256** avec une clé hors base (`MYTBK_PIN_CLE`),
  générés par le système.
- **PIN serveur à 3 chiffres par défaut (14/12/2026)** : réglage `pin.longueur`
  (3 à 6). 3 chiffres = 1000 combinaisons, la sécurité repose sur la limite
  d'essais par caisse (`pin.essais_max` essais puis `pin.blocage_secondes`) et sur
  l'historique des échecs. Seule la longueur du réglage est acceptée : si elle
  change, les anciens PIN ne marchent plus et « Mon PIN serveur » invite à en
  générer un nouveau (colonne `pin_longueur`).
- **Un changement de PIN par jour (15/12/2026)** : le système refuse de donner
  un PIN déjà pris ; régénérer en boucle permettrait donc de deviner quels PIN
  existent. Réglage `pin.delai_changement_heures` (24 h par défaut, 0 = aucune
  limite). Un PIN de mauvaise longueur se remplace sans attendre. Le message
  d'erreur ne dit jamais qu'un PIN est « pris » : il n'y a pas de choix du PIN.
- **Essais de PIN : blocage qui double, remise à zéro réservée au bar
  (14/12/2026)** : avec 3 chiffres et plusieurs dizaines de serveurs, un PIN
  tapé au hasard tombe vite sur quelqu'un. Donc (1) seul le PIN d'une personne
  qui a sa place à cette caisse (serveur ou zident du bar, trésorier du compte)
  remet le compteur d'essais à zéro : avant, n'importe quel PIN valide le
  faisait, et on pouvait essayer ceux des autres sans jamais être bloqué ;
  (2) chaque blocage qui suit sans bon PIN dure le double du précédent, jusqu'à
  `pin.blocage_max_secondes` (10 min par défaut) ; (3) chaque blocage est noté
  dans l'historique (`pin.blocage`). Pour aller plus loin : passer
  `pin.longueur` à 4.
- **En-têtes de sécurité sur toutes les réponses (14/12/2026)** : middleware
  `EntetesDeSecurite` (pas d'affichage dans le cadre d'un autre site,
  `nosniff`, adresse complète jamais envoyée à un autre site, caméra réservée
  au site pour le scan, HSTS en HTTPS sans les sous-domaines). Pas de règle de
  contenu complète (`script-src`) pour l'instant : Livewire et Alpine évaluent
  du code dans la page, il faudrait les passer en mode « CSP » d'abord.
- **Les tests tournent sur MariaDB**, pas sur SQLite : mêmes verrous et mêmes
  contraintes que la prod, pour les règles d'argent.
- **Mail de bienvenue = lien pour choisir son mot de passe** (24 h), plutôt
  qu'un mot de passe envoyé en clair.

## 08/12/2026 — Migration de l'ancienne base (buqueurv5)

Validé avec Adrien le 08/12/2026. Commande : `mytbk:migrer-buqueur`
(guide : [migrer l'ancien Buqueur](guides/migrer-l-ancien-buqueur.md)).

- **Deux branches, deux serveurs** (31/12/2026, demande d'Adrien) : `dev` sert le
  site de test, `main` la prod, chacun sur sa VM avec ses bases. Elles ne
  partagent jamais de données.
- **Les soldes sont repris, l'historique est gardé à part** (31/12/2026, demande
  d'Adrien, remplace « pas l'historique »). Le solde vient toujours d'une ligne
  « report à nouveau » par compte non nul. Tous les anciens buquages sont copiés
  dans `anciens_buquages` (une table par entité), **hors du journal** : les
  mettre dans le journal aurait compté l'argent deux fois, et l'ancienne base ne
  retombe pas sur ses soldes (des lignes ont été supprimées). Ils s'affichent
  dans « Mes buquages » et l'historique du trésorier, sans annulation ni
  contestation. « Consommé depuis le début » suit le calcul de l'ancien MyTBK :
  montants négatifs et volume des lignes non annulées. Les litres n'existent que
  depuis que l'ancien Buqueur les note.
- **Arrondi au centime le plus proche.** L'ancienne base stockait les soldes
  en `float`, parfois avec des fractions de centime.
- **Un solde sous le découvert est repris tel quel** (`autoriserSousLeDecouvert`).
  C'est une dette réelle : la refuser ferait disparaître de l'argent. C'est
  la deuxième exception au découvert, après la contestation bancaire.
- **Prénom, nom et mail deviennent facultatifs.** L'ancienne base n'a que
  buque, fam's, tabagn's et promo, qui servent d'identité dans l'asso. Un
  CSV de complément (prénom, nom, mail) les complète ; un PG sans mail ne
  peut pas se connecter tant qu'un admin ne l'a pas ajouté.
- **ZK (compte 1 ou 2) ou débits interdits → compte bloqué**, avec le motif.
  Le blocage se reprend compte par compte depuis le 28/12/2026 (voir la fin
  de ce fichier) ; débits interdits et ZK temporaire bloquent les deux.
- **`droit_qveur` = 0 → sans alcool.** `droit_tuysse` n'est pas repris : il
  deviendra un rôle tuysse si besoin.
- **Les anciens comptes pian's deviennent des pian's** dans l'entité de leur
  `harpagserie`. Les rôles et leurs membres se créent à la main.
- **Identifiant et mot de passe repris** (27/12/2026, demande d'Adrien, qui
  remplace le choix de ne pas reprendre les mots de passe) : chacun se connecte
  comme avant, avec son identifiant ou son mail. Les mots de passe en clair de
  l'ancienne base sont hachés à la reprise, les empreintes bcrypt gardées.
  Deux PG au même identifiant sont départagés par leur mot de passe.
- **Pas repris** : sexe, poids, photos, alertes financières. L'annuaire des
  boquettes et les fûts du foy's sont repris **en option** (voir plus bas,
  « Migration : annuaire de MyTBK et fûts du foy's »).

## Mode absence et téléphone (08/12/2026)

- **Mode absence, par compte.** Repris de l'ancien site : un PG bloque
  lui-même les débits de son compte 1 (Asso) et de son compte 2 (MP),
  séparément, et les débloque lui-même depuis « Mon compte ». C'est
  distinct du ZK (blocage d'un compte, levé par un admin ou le trésorier).
  - Stocké dans `soldes.absence_depuis`, dans la base de chaque entité, et
    appliqué par `Journal::enregistrer` sous le même verrou que le solde.
  - Refusés : conso et envoi entre PG. Toujours permis : crédits,
    annulations, ajustements, remboursements, report à nouveau (la
    trésorerie doit pouvoir corriger un compte).
  - Chaque changement est noté dans l'historique (`compte.mode_absence`).
- **Le bandeau « environnement de test » n'est plus collant.** Collant et
  au premier plan, il passait par-dessus le menu latéral du téléphone (son
  bouton de fermeture était caché) et décalait la grille de Flux. Il reste
  en haut de page, et un liseré orange fixe, qui laisse passer les clics,
  reste visible en défilant.
- **Téléphone : bouton retour et glissements.** Un bouton retour dans
  l'en-tête mobile (sauf à l'accueil). Glisser vers la droite ouvre le
  menu, vers la gauche le ferme (`resources/js/app.js`, sans bibliothèque).
  Le retour par glissement reste le geste natif du téléphone.
- **L'accueil montre toujours les deux comptes**, avec « pas de compte MP »
  quand il n'existe pas, au lieu de faire disparaître la carte.

- **Le bouton « Retour » mène à la page parente** (13/12/2026, demande d'Adrien) : il ne lit plus l'historique du navigateur (après un envoi, « précédent » ramenait sur le formulaire déjà envoyé). Il affiche « < Parent » (Outils, Accueil, Stock…) d'après la table `Navigation\PageParente` ; une page absente de la table remonte à l'accueil et un test refuse l'oubli. Le geste retour natif du téléphone reste l'historique.

## Caisse : buquage, en caisse et en mode service (08/12/2026)

- **Un seul écran de buquage, deux portes d'entrée.** `Caisse\Ecran` (PC du
  bar, PIN du serveur à chaque validation) et `Service\Caisse` (serveur
  connecté en mode service, sans PIN) héritent tous deux de
  `Caisse\EcranDeBuquage`. Les règles sont dans `App\Domaines\Caisse\Buqueur`,
  communes aux deux.
- **Le panier vit dans le navigateur** (`resources/js/caisse.js`, avec
  Alpine, déjà fourni par Livewire) : chaque appui sur une tuile est
  instantané, sans aller-retour avec le serveur. Le serveur ne fait confiance
  à rien de ce qu'il reçoit : il relit les consos, les prix, les droits et le
  client avant d'appeler le journal.
- **L'identifiant anti double envoi est créé par la caisse** (navigateur),
  une fois par panier. Un double clic, ou un renvoi après une coupure,
  arrive avec le même identifiant et n'est enregistré qu'une fois. C'est
  aussi ce que demandera la file d'attente hors ligne (§ 7.6).
- **Le détail d'un buquage est enregistré par le journal**, dans la même
  transaction que le mouvement (`NouvelleEcriture::$lignes`, table
  `buquage_lignes` dans la base de chaque entité). Le journal vérifie que la
  somme des lignes égale le montant. Le détail MP part avec la purge du
  compte 2, comme le reste du journal MP.
- **Le nom, le prix et le degré sont recopiés dans chaque ligne** : changer
  le prix d'une conso ne touche pas l'historique.
- **Degré en dixièmes** (`degre_dixiemes` : 50 = 5,0 %), pour ne jamais
  stocker de nombre à virgule.
- **Annulation** (§ 3.3, délais en réglages) : le serveur, sans motif
  pendant 10 s (bouton sous le message) ; le serveur, avec motif, jusqu'à
  15 min (liste « Récents ») ; un zident (`AnnulerHorsDelai`) ou le
  trésorier de l'entité, avec motif, à tout moment. Chaque annulation est
  notée dans l'historique (`buquage.annule`), pour le bilan par serveur.
- **Compte sans alcool** : la tuile est grisée et le serveur ne voit que
  « Refusé pour ce compte », jamais la raison (§ 2.6).
- **Recherche tolérante sans bibliothèque** : la base compare déjà sans
  accents ni majuscules ; les fautes de frappe sont rattrapées en PHP
  (distance de Levenshtein) quand la recherche directe trouve peu de monde.
- **Jetons de style** (`resources/css/app.css`) : les écrans utilisent des
  noms (`bg-surface`, `text-texte-doux`, `rounded-tuile`…), jamais une
  couleur en dur. Les futurs thèmes ne changeront que ces variables.
- **L'écran caisse du PC est toujours sombre** (§ 7.1) ; en mode service,
  il suit l'apparence choisie par le PG.
- **Reporté** : alcoolémie (étape 4) ; écran client ; file d'attente hors
  ligne (faite le 26/12, voir plus bas). La gestion des consos et le stock sont
  arrivés à l'étape 6 bis.

## Étape 6 bis : consos et stock (décembre 2026)

- **Domaine `Stock` à part** (`app/Domaines/Stock`) : articles de stock,
  conditionnements (avec code-barres), bons de réception, inventaires et
  `mouvements_stock`. Comme le journal d'argent, un mouvement de stock ne
  se modifie ni ne se supprime : une erreur se corrige par le mouvement
  inverse (`Stock::annuler`, `annulerBon`, `annulerInventaire`).
- **Le stock suit la caisse** : après chaque buquage, `Buqueur` appelle
  `Stock::decompterVente` ; l'annulation d'un buquage remet le stock.
  Une contrainte d'unicité (entité, buquage, article, type) empêche un
  double décompte en cas de double envoi.
- **Une conso consomme N articles** (`produit_articles`). Une pression ne
  consomme rien : le fût se décomptera à la percussion (étape 4).
- **Prix d'achat moyen** = somme payée ÷ articles reçus, sur les réceptions
  non annulées. Il donne la valeur du stock et la marge de chaque conso.
- **Liste de courses** : articles au seuil d'alerte ou en dessous ; on
  propose de revenir au double du seuil, en conditionnements.
- **Lecture des codes-barres : BarcodeDetector, ZXing en repli** (13/12/2026, demande d'Adrien) : douchette USB (elle tape au clavier) ou caméra. Chrome/Edge/Android lisent avec `BarcodeDetector` (rien à télécharger). Safari sur iPhone n'en a pas : on charge alors `@zxing/browser` + `@zxing/library` (dépendances ajoutées, maintenues, chargées à la demande au premier appui sur « Caméra »). HTTPS obligatoire pour la caméra ; refus d'autorisation = message clair, saisie et douchette restent possibles. Servira aussi au micromarché (§ 5 ter).
- **Personnalisation des tuiles** dans « Consos et tuiles » : ordre
  (flèches), couleur (palette ou libre), raccourci F1 à F12 (un raccourci
  déjà pris passe à la nouvelle conso, avec un message), favori, groupe,
  groupe de prix. Une conso vendue ne se supprime pas : on la masque.
- **Retours en arrière** : « Rétablir » le panier (bouton ou Ctrl+Z, 15 s)
  après Vider, ✕ ou « Comme d'habitude » ; « Annuler » après avoir masqué
  une conso, enregistré une réception ou validé un inventaire ; « Retour »
  dans l'annulation encadrée ; « Annuler » sur le pavé du PIN.
- **Interface plus sobre** (demande d'Adrien, 08/12) : on garde
  l'ergonomie inspirée d'Apple, mais l'apparence revient à l'esprit du
  socle : gris neutres, bordures fines, petits arrondis, pas d'effet de
  verre ni de pavé façon iPhone. Seuls les jetons de `app.css` ont changé.
- **Caisse en mode service** : elle est dans `<flux:main>` (gabarit
  `layouts.app.plein-ecran`), sinon le menu latéral la recouvrait sur PC.
- **Pas encore fait** : transfert de stock entre bars, dates de péremption,
  préremplissage Open Food Facts (phase 3).

## Accueil PG : total consommé et exances (08/12/2026)

- **Total consommé** (demande d'Adrien) : par compte, en euros et en litres,
  à l'accueil. Il ne compte que les buquages (`TypeMouvement::Conso`) non
  annulés ; les litres viennent de `buquage_lignes.volume_cl` (une conso
  sans volume ne compte pas). Les buquages de l'ancien site n'étant pas
  migrés, le total part de la refonte, et l'écran le dit. Calcul :
  `App\Domaines\Argent\TotalConsomme` (lecture seule du journal).
- **Exances** (précisé par Adrien) : compte à rebours jusqu'à l'exance 0
  (réglage `exances.date`). Le jour où il reste N jours, on fête l'exance
  des PG des deux dernières prom's du tabagn's (réglages `exances.tbk` et
  `exances.nombre_promos`) dont la fam's vaut N (premier numéro d'une
  fam's double). Le compteur apparaît dès qu'il atteint la plus grosse
  fam's de ces prom's. Seul le jour est affiché : on ne marque ni les
  exances passées ni celles à venir.
- **Écran Réglages** (`/admin/reglages`, permission `ReglagesAvances`) :
  premier écran des réglages avancés, générique (tous les réglages de
  `config/mytbk.php`), avec « Défaut » et « Annuler » sur le dernier
  changement. Nouveaux types de réglage `date` (AAAA-MM-JJ, vide permis)
  et `texte`.
- **Réglages avancés, suite** (13/12/2026, § 6.2) : réglages regroupés par
  thème (`Reglages::GROUPES`), recherche, montants lisibles en euros,
  **confirmation explicite** pour les réglages `sensible`, et historique
  (30 derniers changements, qui/quand/avant/après) avec « Rétablir » sur
  chaque ligne. Rétablir est un nouveau changement, donc lui-même annulable.
  Les réglages des amphis, du rechargement CB et des « modules activés »
  arriveront avec leurs étapes.
- **Confirmation à l'endroit du clic** (14/12/2026) : la confirmation d'un
  réglage sensible et le message « enregistré » avec « Annuler » s'affichent
  sous le réglage concerné (ou sous la ligne d'historique pour « Rétablir »),
  jamais en haut de page : sur téléphone, on ne les voyait pas et le réglage
  ne s'enregistrait pas. Une saisie hors bornes est refusée avant la
  confirmation, avec son message sous le champ (`Reglages::verifier`).

## RGPD (11/12/2026)

Choix validés avec Adrien le 11/12/2026. Détail : [rgpd.md](rgpd.md).

- **Responsable du traitement : l'association I-RESAM Cluny** (statuts 2019,
  siège Résidence Grignard, Cluny). Contact, adresse, hébergeur et responsable
  de l'année sont des **réglages** (`rgpd.*`), pas du code.
- **Effacer = anonymiser, jamais supprimer** : l'identité disparaît, les
  mouvements restent sans nom (comptabilité, § 2.5). **Jamais automatique** :
  seul un admin iresam l'ordonne, et seulement si les soldes sont à zéro et le
  PG hors de tout rôle.
- **La charte ferme le site, pas la caisse** : un bar ne doit pas être bloqué
  parce qu'un client n'a pas lu la charte. La version acceptée, la date et le
  compte sont gardés.
- **Prénom et nom se corrigent seuls ; buque, fam's et mail passent par un
  admin** : ce sont eux qui identifient le PG en caisse et à la connexion.
- **L'historique ne contient jamais de nom ni de mail** (il ne s'efface pas) :
  une correction de nom note le champ changé, pas sa valeur.
- **Durées** : IP de l'historique 12 mois, fichiers d'import 90 jours (réglables,
  bornées), purge chaque nuit. Mouvements du compte 1 : 10 ans (pièces comptables, validé par
  Adrien le 11/12/2026). Compte 2 : purge annuelle existante.
- **Export en JSON**, sans bibliothèque : lisible par un humain et par un
  programme (portabilité).
- **Mentions légales** : directeur de la publication = le président ou la
  présidente de l'association (validé le 11/12/2026).
- **Pas de nouvelle dépendance.**
- **« Sans alcool » encadré** (12/12/2026, demande d'Adrien) :
  - le PG choisit une **durée** (réglages `sans_alcool.duree_min_jours` / `duree_max_jours`) et peut désigner une **personne de confiance** ; la durée finie, le compte repasse « avec alcool » tout seul (commande horaire `mytbk:lever-sans-alcool-termines`) ;
  - qui lève : un admin iresam (toujours), la personne de confiance, et, si c'est imposé, les PG qui ont la permission `ImposerSansAlcool` ; **jamais le PG concerné lui-même, admin compris** (un autre admin le fait) ;
  - la permission `ImposerSansAlcool` est délégable par un chef² ; l'écran est `/sans-alcool` ;
  - un « sans alcool » réglé à la main par un admin (fiche PG) ou repris de l'ancien site n'a pas de date de fin : seuls les admins le lèvent ;
  - la caisse ne lit toujours que `avec_alcool` : la fin de durée est appliquée par la commande horaire, pas à chaque buquage ;
  - pas de nouvelle dépendance.
- **Côté harpag's : negat'ss et buquer pour un service** (11/12/2026, § 4 et 4.1 de la conception) :
  - une **série harpag's est un rôle lié à une entité** (HA = Asso, HMP = MP) ; elle ne touche que le compte de son entité ;
  - **services autorisés par série** : table `services_harpags`, réglée par un admin iresam sur l'écran « Buquer pour un service » ; un service d'une autre entité est refusé ;
  - nouveau type de mouvement `BuquageService` (débit), canal `Harpags`, le service dans `pians_id`, le harpag's dans `operateur_pg_id` ; il n'est **pas** bloqué par le mode absence (§ 3.8) et ne compte pas dans le « total consommé » ;
  - **anti-négatif comme partout, sauf comptes bloqués ou désactivés** (§ 3.8) : motif obligatoire, et c'est la **seule autre utilisation** de `autoriserSousLeDecouvert` après la contestation bancaire ;
  - **montant maximum** par ligne : réglage `harpags.montant_max_centimes` (200 € par défaut) ;
  - **import CSV** : aperçu, tout ou rien, doublon dans le fichier refusé, même fichier deux fois détecté, lot annulable d'un bloc (contre-écritures). Le fichier est vidé après `rgpd.import_conservation_jours` ;
  - **negat'ss** : lecture seule (la remise à zéro en masse est supprimée), export CSV protégé contre les formules ;
  - nouvelle permission `VoirNegatss` ; `BuquerPourUnService` existait déjà ;
  - **pas encore fait** : listes soumises par les bars à valider, carte bleue de l'asso, notification et contestation du zident du service (arrivent avec les contestations, § 3.12) ;


- **Alcoolémie prévisionnelle** (11/12/2026, demande d'Adrien, reprise de l'ancien `alcool_utils.php`) :
  - modèle minute par minute (`App\Domaines\Alcoolemie\ModeleAlcoolemie`) : absorption après un délai, élimination de 0,15 g/L par heure retardée au début d'une série, volume de diffusion = poids × coefficient (0,68 homme, 0,55 femme, 0,641 neutre, 70 kg par défaut) ; toutes les constantes sont des réglages `alcoolemie.*` ; seules la densité de l'éthanol (0,789) et la forme de la courbe d'absorption sont dans le code ;
  - le taux est **recalculé à chaque fois, jamais enregistré** ; il compte les buquages d'alcool des 12 dernières heures sur **les deux comptes** (Asso et MP), buquages annulés exclus ;
  - la caisse affiche le taux estimé, le pic, la tendance, « conduite possible dans… » et, avec le panier, le taux « après ce service » ; seuil par défaut 1,00 g/L ;
  - à l'alerte, par défaut **le serveur décide** (comme l'ancien site) ; le réglage `alcoolemie.blocage_auto` (ex-`zk_debit`) refuse la vente à la place ;
  - **zockage** : un clic du serveur bloque l'alcool du client jusqu'à la fin de la soirée (`alcoolemie.fin_de_soiree_heure`, 6 h par défaut). Il réutilise le « sans alcool » (`SansAlcool::zocker`) : le client ne peut pas le lever, le serveur qui l'a posé peut l'annuler, il se lève tout seul (commande horaire, donc au plus une heure après l'heure réglée) ;
  - **poids et sexe facultatifs**, saisis par le PG dans « Mon compte » : un changement par semaine (`alcoolemie.profil_delai_jours`), pas plus de 10 kg d'écart (`alcoolemie.poids_variation_max_kg`), première saisie libre. Les effacer est toujours possible mais ne remet pas le délai à zéro. Le serveur ne les voit jamais, seulement « valeurs moyennes » ;
  - le sexe est soumis au même délai que le poids (sinon on changerait de coefficient à volonté) ;
  - pas de nouvelle dépendance.
- **Listes de buquage soumises par les bars** (11/12/2026, § 4.1 « les deux circuits ») :
  - le bar prépare une liste (description, montant par unité, PG avec quantité, ajout par prom's / tabagn's, « tous à 0 / à 1 ») avec la permission `SoumettreListeBuquage` ; les harpag's de **l'entité du bar** la valident avec `ValiderListesHarpags` ;
  - le harpag's peut corriger les quantités ou retirer des PG d'une liste en attente, puis **valider (tout ou rien)**, **refuser** (motif obligatoire, vu par le bar) ; le bar peut **retirer** sa liste tant qu'elle est en attente ;
  - la validation crée un lot (`lots_buquage`) : mouvements `BuquageService`, bar bénéficiaire, harpag's opérateur ; **annulable d'un bloc**, comme un import CSV ;
  - une liste ne se décide qu'une fois (la ligne est verrouillée) et chaque PG a un identifiant d'opération fixe : un double clic ne débite pas deux fois ;
  - les services autorisés (`services_harpags`) ne concernent que « Buquer pour un service » : un bar peut toujours soumettre à SES harpag's ;
  - pas de nouvelle dépendance.
- **Exports compta des harpag's et modèles d'import** (11/12/2026, demande d'Adrien) :
  - **chaque import propose son modèle CSV** téléchargeable depuis sa page (règle 14 d'`AGENTS.md`) : comptes, buquages ; les prochains (relevé bancaire…) feront de même ;
  - nouvelle permission `ExporterCompta` : écran « Exports compta » (période, service) avec le **bilan par service** (nombre, buqué, annulé, net) et le **détail des mouvements** du canal harpag's de l'entité ; les deux se recoupent (testé) ;
  - les exports sont notés dans l'historique (`harpags.export_*`) ; les comptes anonymisés n'apparaissent pas avec leur nom ;
  - les negat'ss ont déjà leur export CSV ; la carte bleue et les justificatifs auront les leurs avec leur PR.
- **Justificatifs des entrées de stock** (11/12/2026, demande d'Adrien) :
  - toute réception qui **coûte de l'argent** (un prix payé sur une ligne) exige une pièce : photo (JPEG, PNG, WebP) ou PDF, avec son **total TTC** ; une correction ou un don (aucun prix) la laisse facultative ;
  - exception **« ticket perdu »** avec un motif obligatoire, que les harpag's voient à part ;
  - la réception et sa pièce s'enregistrent **ensemble ou pas du tout** (aucun fichier orphelin) ; le bar peut joindre ou remplacer la pièce d'un bon après coup, sauf si elle est déjà vérifiée ;
  - les harpag's de l'entité du bar (permission `VerifierJustificatifs`) marquent la pièce **« vérifiée »** ou **« à refaire »** (motif lu par le bar) ; chaque décision se défait, et une pièce ne se décide qu'une fois (ligne verrouillée) ;
  - l'écart entre « payé selon le bon » et le TTC de la pièce est signalé, jamais corrigé automatiquement ;
  - le fichier est gardé sur le disque **privé** (`storage/app/private`), servi seulement à l'auteur, au bar, aux harpag's de l'entité et aux admins, avec `nosniff` ; le type est reconnu par le contenu, pas par le nom ;
  - **conservation 10 ans**, jamais purgée (pièce comptable) ; taille max : réglage `justificatifs.taille_max_mo` (8 Mo) ;
  - exports : liste CSV et **archive ZIP** des pièces d'une période (un dossier par bar) ;
  - pas de nouvelle dépendance (`ZipArchive` est dans PHP).
- **Carte bleue de l'asso** (11/12/2026, § 4.2, demande d'Adrien) :
  - **compte Asso seulement** : il faut un rôle lié à l'entité Asso ; jamais de carte pour le compte MP ;
  - deux permissions : `DeclarerDepenseCb` (déclarer, voir les dépenses) et `GererCarteBleue` (prêt, relevé, rapprochement, budgets, vérification des pièces, exports) ;
  - **prêt** : une seule personne a la carte à la fois ; « rendue » et « annuler le retour » ;
  - **dépense** = montant payé, date (pas dans le futur), commerçant, motif, budget facultatif, et **pièce obligatoire** (réutilise `Justificatif` : photo ou PDF, ou « ticket perdu » avec motif). La pièce d'une dépense est vérifiée par ceux qui gèrent la carte, **pas** par les harpag's des bars (permission `VerifierJustificatifs`, qui ne concerne que le stock) ;
  - rien ne se supprime : une dépense se **retire** (puis se rétablit), sauf si elle est rapprochée d'une ligne du relevé ou si sa pièce est vérifiée ;
  - **relevé bancaire** : CSV `Date;Libellé;Montant` (ou Débit/Crédit), modèle téléchargeable, aperçu, tout ou rien ; crédits ignorés ; le même fichier ne s'importe qu'une fois et les lignes déjà connues (relevés qui se chevauchent) sont sautées ;
  - **rapprochement automatique** : même montant et date à moins de `carte_bleue.tolerance_jours` (3 par défaut), la plus proche d'abord, une dépense ne sert qu'une fois. À la main : possible avec un montant différent, l'écart est alors signalé ; « défaire » rend la ligne libre ;
  - trois anomalies affichées : débits sans dépense déclarée, dépenses absentes du relevé (assez anciennes pour y figurer), montants différents ;
  - **budgets** : une enveloppe (nom, prévu, dates facultatives) ; le consommé = dépenses non retirées rattachées ; un budget se ferme mais ne se supprime pas ;
  - exports : dépenses (CSV), relevé (CSV), archive ZIP des pièces + les deux CSV ;
  - pas de nouvelle dépendance.
- **Emprunt de la carte bleue par n'importe quel PG** (11/12/2026, demande d'Adrien) : le PG à qui le trésorier prête la carte peut, sans aucun rôle, **déclarer ses dépenses avec leur pièce et marquer la carte rendue** (lien sur son accueil). Il ne gère rien d'autre ; une fois la carte rendue il ne peut plus déclarer, mais garde la main sur ses propres dépenses (retirer, remplacer la pièce). Le prêt, la vérification, le relevé et les budgets restent au trésorier.
- **Contestations** (11/12/2026, § 3.12 et 4.1) :
  - le PG conteste un de ses **buquages** (caisse ou « Harpag's (service) »), sur les deux comptes, dans les `contestations.delai_jours` jours (60) ; le **zident d'un service** (permission `ContesterPourLeService` sur son bar) conteste un buquage de harpag's fait pour son service ; un buquage ne se conteste qu'une fois, jamais s'il est déjà annulé ;
  - la demande va au **trésorier de l'entité du compte** : un rôle avec la permission `Tresorerie` (portée Asso, MP ou sans portée) ; il est prévenu par mail (sans nom de PG) ;
  - **réponse sous `contestations.delai_reponse_jours` jours (7)** ; passé ce délai la contestation est « en retard » (liste des retards dans l'écran du trésorier) ;
  - **accepter** = contre-écriture (`Journal::annuler`, canal trésorerie ; pour une conso de caisse, `Buqueur::annuler`, donc le stock revient) ; si le buquage a déjà été annulé entre-temps, on le constate sans écrire une seconde fois ; **refuser** exige une réponse ; un refus se **rouvre** ; le demandeur peut **retirer** sa demande tant qu'il n'y a pas de réponse ; une contestation n'écrit jamais d'argent sans l'acceptation du trésorier ; chaque décision est notée, et ne se prend qu'une fois (ligne verrouillée) ;
  - le demandeur est prévenu par mail et **lit la réponse dans MyTBK** (« Mes buquages », ex-« Contester un buquage ») ;
  - les **zidents d'un service sont prévenus** par mail quand des harpag's buquent pour leur service (un mail par buquage seul, un par lot ou liste) ; un mail qui échoue n'empêche jamais le buquage ;
  - RGPD : le motif libre du demandeur est effacé à l'anonymisation (montant, réponse et décision restent), et il figure dans « Mes données » ;
  - pas de nouvelle dépendance.
- **Plusieurs cartes bleues** (11/12/2026, demande d'Adrien) : le trésorier peut **ajouter des cartes** (nom + 4 derniers chiffres, jamais le numéro entier) et les désactiver (jamais supprimer : leurs dépenses y restent). Chaque **prêt** (une personne par carte), **dépense** et **relevé bancaire** est rattaché à une carte ; avec une seule carte active on ne choisit rien, avec plusieurs il faut choisir (celui qui n'a qu'une carte en main déclare dessus d'office). Le **rapprochement** ne mélange jamais deux cartes (auto et à la main). Les cartes déjà utilisées passent sur « Carte de l'asso » à la migration. Les exports indiquent la carte.
- **Retour de la carte à valider** (11/12/2026, demande d'Adrien) : quand un PG (même sans rôle) marque la carte rendue, le prêt passe « à valider » ; il peut encore déclarer un oubli ou remplacer un ticket, ou reprendre la carte (« J'ai encore la carte »). Le trésorier (`GererCarteBleue`) valide la saisie, ce qui clôt le prêt (colonnes `retour_valide_le` et `retour_valide_par_pg_id`) ; il peut rouvrir. Les prêts déjà rendus sont validés par la migration. Pas de nouvelle dépendance.
- **Rôles en lot** (11/12/2026) : sur l'écran d'un rôle, le chef² (ou l'admin) compose une sélection (recherche, ou toute une promo d'un coup, avec retrait un par un) puis l'ajoute au même niveau. Les déjà-membres et comptes inactifs sont passés et comptés ; une seule ligne d'historique `role.membres_ajoutes`.
- **Accueil** (11/12/2026) : 5 mouvements par compte, « Afficher plus » jusqu'à 15, puis lien vers « Mes buquages ».
- **Exports compta : ventes des bars incluses** (11/12/2026, retour d'Adrien : ses buquages de caisse n'apparaissaient pas) : l'écran propose « Quoi » : bars + harpag's (par défaut), ventes des bars seules (consos et leurs annulations, jamais les appros), ou buquages harpag's seuls. Le détail CSV a une colonne « Origine ». Le seeder crée aussi des buquages pour un service (dont une annulation) pour que l'écran ait de quoi montrer.

## Module Commandes : le service burger (13/12/2026, étape 6)

Conception : § 5 du document interne. Domaine `app/Domaines/Commandes`. Les choix ci-dessous sont ceux du fil de code, à relire par Adrien.

- **Un service de commandes est un pian's** qui a une ligne dans `commande_services` (activée par un admin iresam : `Commandes::activerService`). Ce n'est pas une caisse : `a_une_caisse` reste faux, il n'a pas de PC kiosque. Les rôles du service (`roles.pians_id`) portent ses droits : `prendre_commande` (comptoir), `cuisine`, `gerer_produits` (carte), `annuler_hors_delai` (responsable).
- **La carte = les consos du pian's** (`produits` : nom, prix, groupe de tuiles, ordre, actif, stock lié par `produit_articles`). On les gère donc avec l'écran « Consos et tuiles » déjà là, rien de plus à apprendre pour un zident. **Les options** (« sans oignon », « + bacon », suppléments en centimes) sont dans `commande_options`, communes à tout le service (pas de restriction par burger : on n'en a pas besoin pour un service de quelques burgers, et on peut l'ajouter plus tard).
- **Le paiement est un buquage** (`TypeMouvement::Conso`, canal `Caisse`, opérateur = celui qui a pris la commande, `pians_id` = le service), avec le détail des lignes, options comprises (« Burger classique (Sans oignon, Bacon) », prix avec suppléments). Rien ne passe en dehors de `Journal` : ni nouveau type de mouvement, ni nouveau canal, `Journal` et `Argent` ne sont pas modifiés. Les règles de la caisse s'appliquent : compte actif, compte dans l'entité du service, mode absence, découvert, `caisse.montant_max_centimes`, pas d'alcool pour un compte « sans alcool ». Le stock des articles se décompte comme en caisse (`Stock::decompterVente`).
- **L'annulation est la contre-écriture du buquage** (remboursement automatique, `Journal::annuler`) et le stock est remis. « À faire » : le comptoir, la cuisine, celui qui l'a prise ou un responsable, sans motif. **Dès que la préparation a commencé** : un responsable (`annuler_hors_delai`), avec **son PIN** s'il n'est pas celui qui annule (`PinServeur::identifierPourService`, mêmes essais et même blocage que la caisse), et un motif. Une commande **retirée** ne s'annule pas ici : le client a son burger, c'est une contestation ou un geste du trésorier.
- **Idempotence** : l'identifiant de la commande est celui du buquage. Un double appui ne débite et ne crée qu'une commande. Les numéros de ticket (`B-042`, préfixe réglable par service) sont pris sous verrou du service et repartent à 001 **à 5 h du matin** (réglage `commandes.heure_nouveau_jour`), pas à minuit : un service qui finit à 1 h reste dans la même journée.
- **Étapes** : à faire, en préparation, prête, retirée (ou annulée). Un appui fait avancer ; on peut **revenir d'une étape** (erreur d'appui). Si deux écrans appuient en même temps, la commande n'avance qu'une fois (l'écran dit l'étape qu'il montrait).
- **Mises à jour en direct : on interroge toutes les quelques secondes** (`wire:poll`) au lieu d'installer Laravel Reverb. Un service burger, c'est quelques dizaines de commandes par soirée : un poll de 5 s est invisible pour la cuisine, ne demande aucun nouveau processus sur la VM, aucune dépendance (règle 13) et aucun port ouvert. Reverb reste possible plus tard sans changer le reste.
- **Ruptures** : une conso en rupture (`commande_ruptures`) ou une option (`en_rupture`) **disparaît de la prise de commande** jusqu'à la fin de rupture (cuisine ou responsable de la carte). Les caisses des bars ne sont pas touchées (le micromarché et les bars gardent leur propre logique).
- **Notification « prête »** : l'appli n'a pas encore de notifications poussées (§ 7.5). En attendant, le client voit sa commande passer à « Prête » sur son accueil MyTBK, qui se rafraîchit seul.
- **Écran cuisine** (13/12/2026) : colonnes À faire, En préparation, Prête, Retirée (les retirées restent visibles 30 min pour corriger un appui). Le chrono d'un ticket qui attend passe à l'orange (8 min) puis au rouge (15 min), réglables, et **les minutes restent écrites avec « à surveiller » ou « en retard »** : la couleur seule ne dit rien. Le récap « à produire » compte par conso, avec les options (« 3 Végé, dont Sans oignon 2 »). Les ruptures se déclarent d'un appui depuis l'écran cuisine.
- **Suivi du client** : bloc « Mes commandes » sur l'accueil (en cours, et terminées depuis moins d'une heure, réglable) qui se rafraîchit toutes les 5 s, ou une fois par minute s'il n'y a rien d'en cours, et page « Mes commandes » (50 dernières). Une commande prête s'affiche en vert, avec l'icône et la phrase « à retirer au comptoir ».
- **Écran public des numéros prêts** (option) : un écran de la salle à une **adresse secrète** (32 caractères au hasard) créée, changée ou coupée par la cuisine. Sans connexion, **que des numéros de ticket**, jamais un nom ni un montant, limité à 60 appels par minute. Choix de l'adresse secrète plutôt qu'un compte « écran » : une TV de salle n'a pas de clavier, et changer l'adresse coupe tout de suite l'ancien écran.
- **RGPD** : une commande est une donnée sur une personne : dans l'export, dans le registre `docs/rgpd.md` (10 ans comme le buquage), et le motif libre d'une annulation est effacé à l'anonymisation.
- **Bilan de fin de service** (13/12/2026) : `service/commandes/bilan` (permission `Cuisine`, lien « Bilan » dans l'en-tête de la cuisine) résume une journée de service : tickets servis, consos servies, encaissé, remboursé, ce qui s'est vendu avec les options choisies et leur montant, les annulations avec leur motif (avant ou après le début de la préparation), l'attente moyenne et la plus longue entre la commande et « prête ». Les tickets annulés ne comptent ni dans les ventes ni dans l'encaissé. On remonte les jours un par un, jamais au-delà de la journée de service en cours. Lecture seule, pas d'export CSV : les ventes du burger sont déjà dans les exports compta (buquages du pian's). Guide : `docs/guides/service-burger.md`.

## Étape 4 : percussion des fûts et stats du bar (décembre 2026)

- **Percussion** (`Stock::percuter`) : un fût mis en perce sort du stock (un de moins, mouvement de type `percussion`, tireuse facultative notée dans le motif). C'est là que le fût se décompte, car une pinte ne consomme rien à la vente (voir étape 6 bis). Impossible s'il n'y en a plus en stock. Une erreur se corrige comme les autres mouvements, par « Annuler » dans les derniers mouvements (mouvement inverse). Pas de « fût vide automatique » : à rediscuter si on en a besoin.
- **Stats du bar** (`/service/stats`, permission `VoirStats`, rôle de bar en mode service) : sur une période (30 derniers jours par défaut), nombre de buquages, montant et litres, ventes par conso (classées par quantité ou par litres) et par heure, export CSV. Seuls les buquages de caisse du bar comptent, sans ceux annulés ; nom et prix sont ceux du moment de la vente. Lecture seule du journal, aucune nouvelle dépendance (histogramme en HTML).
- **Lien pinte → fût** (12/12/2026, demande d'Adrien, surtout pour le foy's) : un article de stock peut être **un fût** (volume en litres, champ de la fiche article) et une conso (pression, pinte) dit **de quel fût elle sort** (champ « Pression ou pinte : de quel fût ? », volume de la conso obligatoire). Plusieurs sortes de fûts en même temps (blonde, blanche, triple…), chacune suivie à part. Tout se calcule (`App\Domaines\Stock\Futs`) : *restant = volume du fût − volume des consos liées vendues depuis sa percussion* ; un buquage annulé « rend » son volume. Les ventes d'avant la percussion ne comptent pas.
- **Bande des fûts à la caisse** : sous l'en-tête, discrète, une ligne par fût du bar (nom, jauge, litres restants, fûts en réserve), mise à jour toutes les 30 s ; « bientôt vide » sous `stock.fut_alerte_pourcent` (15 % par défaut, réglable), « à changer » à zéro, « à percuter » s'il y a de la réserve mais aucun fût en perce. Le fût en perce se voit aussi dans l'écran Stock. Pas de décompte automatique du fût du stock : la percussion reste un geste (un fût vide ne se « percute » pas tout seul).
- **Fausses données du foy's** : fûts de blonde et de blanche (30 L), de triple, de cidre et de limonade (20 L), pressions et pintes liées, un fût en perce de chaque sauf la limonade (à percuter, la caisse le propose), et le fût de triple n'a plus que 2 L. Le chef² du foy's se connecte avec `foys@example.test` / `password` (comptes fictifs du seeder uniquement).

## Déploiement automatique du test (12/12/2026)

- **La VM tire, GitHub ne pousse pas** (demande d'Adrien, cahier des charges VM § 7) : un minuteur systemd lance `deploiement/mytbk-maj-test` toutes les 2 min. Aucun secret, aucune clé SSH, aucun accès entrant (dépôt public, lecture anonyme). Le script ne déploie que si le contrôle **« tests »** de la CI du dernier commit de `main` est vert (API publique `check-runs`) ; « debordements » (long) n'est plus attendu (demande d'Adrien, 23/12).
- Le test garde ses données : seulement `migrate --force`, jamais de seed automatique. Repartir de fausses données = `migrate:fresh --seed` lancé à la main sur la VM. Jamais en prod, qui se déploie à la main sur tag.
- En cas d'échec le site reste en maintenance et le commit fautif n'est pas rejoué en boucle. Pas de nouvelle dépendance. Guide : `docs/guides/deployer-le-test.md`.
- **`deploiement/` = ce qui tourne sur la VM** (12/12/2026, choix d'Adrien) : la première version du dépôt (#24) n'avait jamais été installée et ne marchait pas sur la VM (dossier personnel de `www-data` non inscriptible → `npm ci` en échec ; `composer install --no-dev` → plus de Faker pour les seeders). On garde le script installé à la main : dossier personnel `/var/lib/mytbk-deploiement`, Composer **avec** les dépendances de dev, `TimeoutStartSec=15min`.
- **Percussion proposée à la caisse** (12/12/2026, demande d'Adrien) : quand on buque une conso liée à un fût qui n'a aucun fût en perce (ou dont le fût est fini) alors qu'il en reste au moins un en stock, la caisse ne buque pas tout de suite : le serveur valide « Percuter et buquer », « Buquer sans percuter » ou revient au panier. La percussion passe avant le buquage (pour que la vente compte sur le nouveau fût) et elle est annulée si le buquage est refusé. C'est le serveur qui décide, jamais sans validation ; le client de la caisse ne peut répondre qu'oui ou non, la liste des fûts est recalculée côté serveur. Sans réserve en stock, rien n'est proposé.
- **Fût déclaré vide** (12/12/2026, demande d'Adrien) : un fût peut être fini en vrai avant que l'écran le dise. On clique sur sa jauge à la caisse (le serveur valide, avec son PIN au PC du bar) ou on utilise « Le fût est vide » dans l'écran Stock : le fût est fermé, avec l'option **percuter le suivant d'un geste** (il en reste en stock). C'est un mouvement de stock de quantité 0 (`fut_vide`), annulable comme les autres (le fût redevient en perce). Le fût n'est pas décompté une seconde fois du stock. **Le restant se calcule maintenant par fût** : le fût en perce est celui de la dernière percussion, tant qu'il n'est pas déclaré vide ; une nouvelle percussion ferme aussi le précédent.
- **Litres par fût dans les stats** : pour chaque sorte de fût, litres servis sur la période, fûts percutés, fûts déclarés vides et **écart** (volume du fût − litres servis, sur les fûts déclarés vides) : mousse, fond de fût, fuite ou erreur de service.
- **Clavier du téléphone et caisse** (12/12/2026, Samsung d'Adrien) : la caisse occupe la hauteur de l'écran et seules ses zones internes défilent. Sur Android, après avoir fermé le clavier par le geste retour, les tuiles ne défilaient plus. On demande au navigateur de **réduire la page** quand le clavier s'ouvre (`interactive-widget=resizes-content` dans la balise viewport, ignoré par l'iPhone), la caisse **quitte le champ** quand le clavier se ferme, n'ouvre plus le clavier toute seule sur téléphone (seulement au PC du bar, souris/clavier), et les glissements du menu ignorent le bord de l'écran (zone du geste retour).
- **Caisse sur téléphone = page qui défile** (12/12/2026, retour d'Adrien après la #28) : sur grand écran, la caisse tient dans l'écran et seules les tuiles défilent ; sous le breakpoint `lg`, c'est la page entière qui défile (en-tête du téléphone collant, barre du panier fixe en bas). Les zones internes de hauteur fixe se bloquaient sur Android après la fermeture du clavier. On retire aussi la remise en haut de page de la #27, qui ferait sauter une page qui défile.
- **Choisir le client au doigt** (12/12/2026, retour d'Adrien sur téléphone) : « Client ? » remonte à la recherche et ouvre le clavier (même sur téléphone, c'est le geste du doigt qui l'autorise). La liste des noms défile seule, au-dessus du clavier ; un appui sur un nom ne retire pas la main au champ avant le choix (le clavier ne se ferme pas sous le doigt), puis le clavier se range. Sur téléphone, les messages de la caisse s'affichent en bas, au-dessus de la barre du panier, pour ne pas couvrir la liste des noms. Pendant la recherche du client, la barre du panier et les messages s'effacent sur téléphone : au-dessus du clavier, la barre couvrait la liste des noms quand il y en avait beaucoup.
- **5 noms au plus dans la recherche du client** (12/12/2026, demande d'Adrien) : la recherche « tar » proposait 8 noms, trop pour un téléphone clavier ouvert. Le nombre devient le réglage `caisse.resultats_recherche` (défaut 5, de 3 à 15).
- **Gestion déléguée : les chef² reçoivent les droits autorisés** (12/12/2026, demande d'Adrien) : quand l'admin autorise une permission pour un rôle dont la gestion est déléguée, elle est ajoutée aussitôt au niveau chef² (sinon « tu ne l'as pas toi-même » en les redonnant, et il fallait la donner deux fois). Au retrait, la permission disparaît de tous les niveaux du rôle (comme avant) : elle n'existe que dans le rôle, donc rien ne la fait « tenir d'ailleurs ». Sans gestion déléguée, rien n'est ajouté. Annulable : l'admin peut la retirer du niveau chef² via la modification du niveau.
- **Annuaire = rôles + personnes** (12/12/2026, demande d'Adrien, étape 5) : les « boquettes » de l'ancien site deviennent des **rôles sans droit** et le boul'ss devient le **grade (niveau)** : une seule notion. La page `annuaire` (tout PG connecté) cherche un rôle ou une personne et classe les membres par grade puis prom's, ou par prom's puis grade. Le **téléphone** est une donnée facultative (`pg.telephone`), saisie par le PG dans Mon compte ; **visible de tous les PG connectés, masquable par le PG** (`telephone_masque`, choix d'Adrien). La règle de visibilité est dans `Telephone::visible()`. Export, anonymisation et registre RGPD mis à jour ; l'historique ne note jamais le numéro.
- **Tuysse et Qveur** (13/12/2026, demande d'Adrien, étape 5) : les deux pages de liens de l'ancien MyTBK deviennent des pages du menu PG, derrière les permissions `voir_tuysse` et `voir_qveur` (qui remplacent les droits par PG). Dépôt public : **aucun mot de passe, aucun numéro dans le code**. Les adresses, mots de passe partagés et le contact d'envoi sont des **réglages** (groupes Tuysse et Qveur) ; un réglage `secret` n'est jamais noté en clair dans les historiques. Les adresses ne deviennent des liens que si elles commencent par `https://`. Les **V-cards** ne sont plus des fichiers : elles sont générées depuis l'annuaire, par prom's (les plus récentes, `exances.nombre_promos`), sans les numéros masqués par leur PG. Les polices Trad's sont dans `resources/polices/`, servies seulement aux PG qui ont le droit.
- **CI en parallèle** (13/12/2026, demande d'Adrien) : `php artisan test --parallel --processes=4` (dépendance de dev `brianium/paratest`, une ligne ici comme l'exige la règle 13). Laravel crée une base principale par processus ; `tests/TestCase.php` crée aussi une base MP et une base Buqueur par processus (suffixe `_test_N`, ajouté par `config/database.php` seulement quand `TEST_TOKEN` existe, donc rien ne change en lancement normal). Mesure : tests de 69 s à 28 s, CI de 1 min 55 à 1 min 20. En local : `php artisan test --parallel` marche aussi, à condition que l'utilisateur MariaDB puisse créer des bases `mytbk%`.

## Micromarché en libre-service (13/12/2026, étape 6 ter)

- **Un pian's « en libre-service »** (colonne `pians.libre_service`) : c'est lui, le micromarché. Le site en prend le premier actif ; le pian's « micromarche » des anciennes données est marqué par la migration. Il n'a pas de caisse (`a_une_caisse` faux) : le PG achète tout seul sur son téléphone.
- **L'argent passe par le journal, comme la caisse** (`App\Domaines\Micromarche\Micromarche`) : un achat est une `conso` du pian's, nouveau canal `micromarche`, le PG est lui-même l'opérateur, le motif est le ticket (« Micromarché : 3 articles »). Découvert, mode absence, ZK, désactivé, sans alcool (§ 2.6) et blocage d'alcoolémie (réglage) s'appliquent. Le stock suit (`Stock::decompterVente`). `Buqueur` n'est pas touché : il exige un serveur et un PIN, ce qui n'a pas de sens ici.
- **Pas de permission pour acheter** : tout PG actif qui a un compte dans l'entité du micromarché peut acheter (réglage `micromarche.ouvert` pour fermer d'un coup). La gestion (stock, consos, suivi) passe par les permissions existantes `GererStock` et `GererProduits`, sur le rôle du pian's en mode service : aucune nouvelle permission à attribuer.
- **Garde-fous réglables** : plafond par achat (20 € par défaut), plafond par jour et par PG (40 €, achats annulés exclus), annulation d'un appui pendant 10 s. Au-delà, le PG passe par la contestation (« Mes buquages ») comme pour n'importe quel buquage. L'annulation d'un achat micromarché par contestation écrit la contre-écriture mais ne remet pas l'article en stock (l'article a été pris : c'est à l'inventaire de dire l'écart).
- **Le stock n'empêche jamais un achat** : en libre-service le stock théorique peut être faux ; l'écart se voit à l'inventaire (écran de suivi). Un stock négatif est donc possible et visible.
- **Un code scanné** : soit un code interne `MMK-<n°>` (articles sans code-barres, page des codes imprimés), soit l'EAN d'un article de stock vendu à l'unité (la conso qui consomme exactement ce conditionnement). L'EAN d'un carton est refusé avec un message clair. Aucune nouvelle dépendance : le scan réutilise `scanCamera` (PR 50).
- **Écran du micromarché** (13/12/2026) : `/micromarche`, une page pour le téléphone, de haut en bas : solde, scan (caméra, douchette ou clavier, la caméra reste ouverte entre deux articles), panier (+ / − / ✕, solde après l'achat, reste possible aujourd'hui), liste des articles avec recherche pour ceux sans code-barres. Le panier est **gardé côté serveur et verrouillé** : le navigateur ne peut envoyer ni prix ni quantité, seulement « j'ai scanné ce code » ou « j'ai touché cette tuile ». Un double appui sur « Acheter » ne débite qu'une fois (même identifiant d'achat). Après l'achat : le ticket (articles, total, solde) et « Annuler (10 s) », puis « Nouvel achat ». Pas de photo sur les tuiles pour l'instant (pas de dépôt d'image dans le site) : nom et prix.
- **Suivi du micromarché** (13/12/2026, étape 6 ter, 3/3) : `service/micromarche` pour le gestionnaire (rôle du pian's en libre-service, mode service, permission `GererStock`). Il montre les ventes (aujourd'hui, 7 et 30 jours, achats annulés exclus) et les **écarts d'inventaire dans le temps** : pour chaque inventaire, les articles manquants (stock compté inférieur au stock théorique), les articles en trop, et un **taux = manquants / (articles vendus depuis l'inventaire précédent + manquants)**, en nombre d'articles pour ne pas dépendre des prix (la valeur au prix d'achat moyen est montrée à côté). Au-dessus de `micromarche.ecart_alerte_pourcent` (10 % par défaut), un bandeau dit de renforcer (inventaires plus fréquents, rappel affiché sur place, présence aux heures de pointe). Les lignes d'un inventaire annulé ne comptent plus. Lecture seule : réception, inventaire et stock restent les écrans du domaine `Stock`, sans nouvelle permission.
- **Codes à imprimer** (13/12/2026) : `service/micromarche/codes` (permission `GererProduits`) donne pour chaque article sans code-barres un **Code 128** (jeu B, 106 motifs et une somme de contrôle, écrits à la main dans `CodeBarres128` : aucune dépendance, vérifié contre un encodeur indépendant) qui encode `MMK-<n°>`. Imprimer la page et l'afficher sur place ; le PG scanne ces codes comme les autres. Impression en noir sur blanc quel que soit le thème (jetons `papier` et `encre`, seule exception documentée aux couleurs liées au thème, car un code-barres doit rester noir sur blanc). Pas de QR code : le lecteur du site ne lit que les codes-barres linéaires.
- **Exports compta et micromarché** (13/12/2026) : les ventes du micromarché (et leurs annulations) font partie des « ventes des bars » de l'écran Exports compta, avec l'origine « Micromarché » dans le détail CSV. Les stats du bar (`service/stats`) les comptaient déjà.
- **Fausses données** : le seeder crée le micromarché (7 articles avec code-barres EAN valides de la plage interne 200, 3 sans code : pomme, banane, cookie maison), quatre semaines d'achats de PG, une réception, et deux inventaires dont le dernier dépasse le seuil d'alerte. Le gestionnaire fictif se connecte avec `micromarche@example.test` / `password`.
- **Sondages** (13/12/2026, étape 6 quater, choix faits en autonomie pendant la nuit, à valider par Adrien) : domaine `app/Domaines/Sondages`, permissions `creer_sondage` et `publier_sondage` (délégables, un admin iresam a les deux). Cycle : brouillon → proposé → publié, ou refusé avec une raison (le créateur corrige et repropose), puis clôturé plus tôt ou annulé avec une raison. Choix de détail :
  - **Vote anonyme = deux tables sans lien** : `sondage_participations` (« X a voté », sans date ni numéro) et `sondage_bulletins` (identifiant tiré au hasard, ni PG ni date). Rien dans l'historique quand on vote. **Un vote anonyme ne se change donc pas** (retrouver l'ancien bulletin le relierait au PG) : l'option « changer son vote » n'existe que pour un vote public.
  - **Un vote hors délai** n'est possible que pour un sondage **obligatoire** (pour se débloquer) ; il est noté `hors_delai` et ne compte jamais. Pour un vote anonyme hors délai, seul « X a voté » est écrit.
  - **Résultats** : visibles à la clôture pour les PG visés et ceux qui gèrent ; en direct, un PG ne les voit **qu'après son propre vote** (pour ne pas influencer son choix). Le créateur et ceux qui publient voient la participation en continu, jamais les résultats avant la clôture si le sondage les cache.
  - **Un PG arrivé après la publication** d'un sondage obligatoire n'est pas bloqué par lui. Comptes désactivés, archivés, temporaires (`expire_le`) et anonymisés ne sont jamais visés. Un sondage annulé ou purgé ne bloque plus.
  - **Celui qui publie peut valider son propre sondage** (petite asso, un admin a les deux droits) ; l'historique garde qui a fait quoi. Pour un sondage obligatoire il coche explicitement qu'il accepte le blocage, noté dans `obligation_acceptee_par_pg_id` et l'historique.
  - **Heures à l'heure de l'asso** : le serveur compte en UTC, les sondages lisent et affichent en `Europe/Paris` (`Sondage::FUSEAU`). Les autres écrans (amphi…) qui saisissent une heure devront en faire autant.
  - **Pas de notifications push pour l'instant** (aucune infrastructure de notifications dans l'appli) : un sondage à voter est signalé dans la page Sondages et (PR suivante) sur l'accueil, et un sondage obligatoire clos est annoncé comme bloquant. Le refus se lit sur le brouillon du créateur. À brancher quand l'appli installable existera (§ 7.5).
  - **RGPD (durée choisie : 24 mois, réglage `sondages.conservation_mois`)** : 24 mois après la clôture, « qui a voté » et, pour un vote public, le lien PG-bulletin sont effacés (`Sondages::purgerLesAnciens`, appelé par `PurgeDonnees`) ; les totaux restent (`totaux_purges`). Anonymisation d'un compte : ses participations, dispenses et liens de bulletins disparaissent, les bulletins restent sans nom. Un vote public affiche « qui a voté quoi » à ceux qui voient les résultats, après avoir prévenu le PG avant son vote.
  - **Dispenses** : réservées à ceux qui publient (et admins iresam) ; motif libre, effacé à l'anonymisation ; l'historique ne note ni nom ni motif.
- **Où le vote obligatoire bloque** (13/12/2026, sondages 2/2) : `Sondages::bloquantPour($pg)` est appelé par `Buqueur::verifierClient` (donc la caisse du bar, le mode service et les commandes burger) et par `Micromarche::acheter`. Le serveur lit « Sondage à voter : « titre » » dans le refus ; le PG du libre-service lit un message à la première personne. Ne sont **pas** bloqués : le rechargement, les envois entre PG, les buquages harpag's et trésoriers (`BuquagesDeService` n'appelle pas `verifierClient`). L'accueil du PG affiche un rappel (sondages à voter, ou le blocage en rouge).

## Réservation d'amphi (13/12/2026, étape 6 quinquies)

- **Qui gère** : un amphi a un **rôle gestionnaire** (colonne `amphis.role_id`) ; un rôle peut gérer plusieurs amphis, un amphi n'a qu'un rôle. On gère un amphi si on est membre de ce rôle à un niveau qui a la permission `GererAmphis`. Un amphi sans rôle n'est géré que par les admins iresam. Un gestionnaire crée des amphis pour ses propres rôles seulement. Tout PG connecté peut réserver (aucune permission).
- **Rien n'est réservable hors d'une plage** que le gestionnaire ouvre (amphi, jour, heures). Deux plages d'un même amphi ne se chevauchent pas. Une plage annulée se rouvre ; ses réservations se rétablissent une à une.
- **Modifier ou reporter** (02/01/2027) : une plage ouverte change d'amphi (le lieu), de jour, d'heures ou de titre. Les créneaux réservés suivent le début (ou gardent leurs heures, au choix), les personnes concernées sont prévenues, et la modification est refusée plutôt que d'annuler un créneau qui ne tient plus. L'état d'une réservation (confirmée…) ne change pas.
- **Créneaux** : durée de 5 à 30 minutes par pas de 5, comptés depuis le début de la plage ; ces trois nombres, le nombre de créneaux par personne et par plage (1), le délai de dépôt, la taille maximale et la conservation sont des réglages `amphis.*`. Un créneau pris n'est plus proposé (verrou sur la plage pendant la réservation, pas de chevauchement possible même à deux au même instant).
- **États** : *en attente* → *confirmée*, ou *déplacée* (le gestionnaire l'a changée de créneau, elle compte), ou *annulée*. Le gestionnaire annule avec une **raison obligatoire** que la personne lit ; **tout se défait** : « Rétablir » (si le créneau est encore libre), rouvrir une plage annulée.
- **Le calendrier montre le titre** des créneaux pris, jamais le nom ni la description (le formulaire le dit à côté du champ, bulle « i »).
- **Heure limite du PDF** : « 10 minutes avant le début de la plage », pas avant le premier créneau pris, pour qu'une nouvelle réservation ne ferme pas les dépôts des autres après coup. Après, seul le gestionnaire peut ajouter ou remplacer un fichier.
- **PDF** : contrôlé sur son contenu (`%PDF-`), gardé sur le disque privé (jamais public), servi à son auteur et au gestionnaire seulement, effacé **7 jours après la fin de la plage** (`amphis.pdf_conservation_jours`, décision de la conception du 08/12) par la purge de nuit. Quand le PG annule lui-même, son PDF est effacé aussitôt ; quand le gestionnaire annule, il est gardé pour pouvoir rétablir. Zip de la plage : fichiers numérotés dans l'ordre de passage plus `ordre-de-passage.txt`.
- **Taille** : défaut 10 Mo, car Livewire limite l'envoi à 12 Mo (`config/livewire.php`) et PHP à `upload_max_filesize` ; monter le réglage demande de changer ces deux limites.
- **Heures** : la base garde des instants UTC comme tout le site ; les écrans d'amphi se tapent et se lisent à l'heure de l'école (réglage `amphis.fuseau`, Europe/Paris), via `App\Domaines\Amphis\Horloge`.
- **Notifications** : mail (comme les contestations) quand le gestionnaire confirme, déplace, annule ou rétablit ; un mail qui échoue ne bloque jamais l'action. À rebrancher sur les notifications de l'appli web quand elles existeront (§ 7.5).
- **Projection** (`service/amphis/plages/{plage}/projection`) : l'ordre de passage à gauche, le PDF dans un cadre, précédent / suivant et flèches du clavier ; une présentation sans PDF montre son titre et sa description. Pas de bibliothèque : le lecteur PDF est celui du navigateur.
- **RGPD** : export des réservations, anonymisation (titre et description effacés, PDF supprimés, le créneau reste), registre dans `docs/rgpd.md`. Pas de nouvelle dépendance.

## Listes repliables, réglages en familles, permissions par section (13/12/2026)

- **Consos** : « En caisse » est rangée par groupe de tuiles (chaque groupe se replie), avec recherche et « Tout replier » ; groupes de tuiles, groupes de prix et masquées sont repliés au départ. Les flèches échangent avec la conso voisine **du même groupe**. Tout se passe dans le navigateur (`resources/js/repli.js`, `<x-repli>`), sans aller-retour avec le serveur.
- **Réglages** : 6 familles (`Reglages::FAMILLES`) qui contiennent les thèmes (`GROUPES`), toutes repliées au départ ; la recherche (dans le navigateur) ouvre ce qui correspond. **Les montants se tapent en euros** (l'écran convertit, la base garde des centimes) ; « Enregistrer » n'apparaît que sur la ligne modifiée, « Défaut » que si la valeur diffère du défaut. `config/mytbk.php` parle encore de centimes dans ses explications : `Reglages::explication()` les traduit à l'affichage, en attendant que le fichier soit nettoyé.
- **Permissions** : rangées par section (`Permission::section()`), avec compteur et case « Tout » par section, dans la liste des permissions autorisées et dans la fenêtre d'un niveau.
- **Mot de passe** : l'œil (`viewable`) sur tous les champs ; pas sur les PIN.

## Accent I-Resam, feuille posée et mouvement (13/12/2026)

- **Accent violet I-Resam** (`#54489a`, `#b4a8f0` en sombre) au lieu du teal, choisi par Adrien sur les maquettes : c'est la couleur de la barre oblique du logo de l'ancien site. Elle sert aussi d'accent à Flux (bouton principal, cases, interrupteurs). La caisse garde ses couleurs (`bg-marque`).
- **Dégradé I-Resam** (`--mytbk-degrade`, la « ligne » de l'ancien site, rose → bleu) : cadre des grands liens d'action et barre de chargement entre deux pages. Les petits boutons restent en violet plein.
- **Logo** : la barre oblique dégradée redessinée en SVG (`app-logo-icon`, `public/favicon.svg`), au lieu du « χ » provisoire. Fichiers d'origine gardés hors dépôt.
- **Feuille posée** sur PC : la page est une feuille blanche sur un socle gris, le lien courant du menu est une petite feuille. Sur téléphone, rien ne change.
- **Mouvement** : appui qui s'enfonce et rebondit, lien du menu courant dès le clic, blocs de page qui arrivent l'un après l'autre ; rien au-delà de 300 ms. Réglage « Animations » dans Apparence (gardé dans le navigateur, comme la taille du texte), qui suit par défaut le réglage du téléphone. Pas de bibliothèque : du CSS et quelques lignes d'Alpine.

## Blocage automatique des negat'ss à 3 h (13/12/2026)

- **Règle** (§ 3.3) : un compte encore négatif, dans l'une ou l'autre entité, à l'heure de coupure passe « ZK » ; il est débloqué dès qu'il n'est plus négatif. Le négatif est ainsi limité à une soirée.
- **Réglage** `argent.heure_blocage_negatss` (3 par défaut, 0 à 23). La tâche `mytbk:bloquer-negatss` tourne toutes les heures et n'agit qu'à cette heure ; `--maintenant` force. `mytbk:lever-blocages-negatss` tourne toutes les 5 minutes.
- **Seuls les blocages automatiques sont levés automatiquement** : on les reconnaît à leur motif (`BlocageNegatss::MOTIF`). Un ZK mis par le PG ou un admin reste.
- **Le ZK était global** (un seul état par PG) jusqu'au 28/12/2026 : il est maintenant propre à chaque compte (voir la fin de ce fichier).
- **Prévenir le PG** (14/12) : alerte sur l'accueil (`Livewire\Rechargement\AlerteNegatif`) tant qu'il est négatif, avec « Recharger » si le rechargement en ligne est ouvert et le compte Asso négatif ; une fois bloqué, elle dit que le ZK se lève tout seul (le message ZK générique « vois le trésorier » n'est plus montré pour ce motif). Mail de rappel `mytbk:prevenir-negatss` (toutes les heures, n'agit qu'à `argent.heure_rappel_negatss`, minuit par défaut ; coupé par `argent.rappel_negatss_actif`) : un mail au plus par PG sur 20 h (trace `negatif.prevenu` dans l'historique), seulement aux comptes actifs avec un mail.

## Modules du site allumables et éteignables (13/12/2026)

- **Réglages `modules.sondages|amphis|commandes|micromarche`** (1 = allumé, défaut ; 0 = éteint), dans la famille « Modules du site » de l'écran Réglages. `Modules::actif()` les lit.
- **Un module éteint disparaît** : ses routes répondent 404 (middleware `module:<nom>`), il n'est plus dans le menu, dans les outils du mode service ni sur l'accueil, et **il ne bloque plus rien** (le vote obligatoire des sondages ne bloque plus la conso ; le micromarché n'a plus de bar). **Rien n'est supprimé** : on le rallume sans rien perdre.
- Pour une simple pause du micromarché (inventaire), on garde `micromarche.ouvert` : l'écran reste là et explique.
- Pas de module pour l'annuaire, la caisse ni la compta : ce sont les fonctions de base du site.

## Préparation du rechargement (étape 7, 13/12/2026)

- **Deux familles de flux, bien séparées** : (1) *à l'ancienne*, par une personne : liquide, chèque, virement, CB encaissée par les harpag's ; (2) *automatique* : HelloAsso en ligne puis SumUp au comptoir, qui créditent seuls après relecture du paiement (étape 7, pas encore branchée).
- **Permission `RechargerALAncienne`** (« Recharger un compte à l'ancienne »), délégable par un chef² : on la donne à un rôle (trésorier, harpag's…) sans toucher au code. Pour garder l'ancien fonctionnement le temps de la transition, il suffit de l'attribuer. `ApproLiquideMp` suffit pour le liquide du compte MP.
- **`Rechargements::crediter`** : vérifie la permission, le moyen (le compte MP ne se recharge qu'en **liquide** ; jamais de CB ni de chèque sur le compte 2), que le PG a un compte dans l'entité, et les bornes `rechargement.montant_min_centimes` / `montant_max_centimes` ; écrit au Journal au nom de l'auteur, la référence (n° de chèque…) en motif, et note l'historique. L'annulation reste la contre-écriture du Journal. **Pas encore d'écran** : le terrain est prêt, l'écran viendra avec l'étape 7.
- **Types de mouvement** ajoutés : `ApproCheque`, `ApproVirement` ; la CB des harpag's est une `RechargeCb` (compte Asso seulement, comme avant) avec le canal `Harpags`.
- **Réglage `rechargement.helloasso_actif`** (0) : interrupteur prévu pour ouvrir le rechargement en ligne quand HelloAsso sera branché ; sans effet pour l'instant.
- **À faire à l'étape 7** : HelloAsso (paiement relu côté serveur, un crédit par paiement, remboursement par le trésorier chez le prestataire), terminal SumUp, notification du PG au passage en négatif, écran de rechargement à l'ancienne.

## Écran de rechargement à l'ancienne (étape 7, 14/12/2026)

- **Écran en mode service** (`service/recharger`, `Livewire\Rechargement\RechargerUnCompte`), ouvert au rôle choisi s'il a `RechargerALAncienne` ou `ApproLiquideMp`. Le compte est celui du rôle (entité de la série, ou de son bar) ; un rôle lié à rien choisit. Comme pour les harpag's, c'est le rôle choisi qui compte, pas tous les rôles du PG.
- **Référence obligatoire** pour le chèque (n° et banque) et le virement (date et libellé) : la compta les rapproche du relevé. Facultative pour la CB harpag's (n° du ticket TPE). 100 caractères au plus.
- **Annuler** = `Rechargements::annuler` : seulement un rechargement à l'ancienne (pas un rechargement HelloAsso, pas une conso), par quelqu'un qui aurait pu le faire ; contre-écriture au même canal, découvert appliqué. Pas de délai : un chèque peut être refusé des jours après.
- **Un rechargement lève tout de suite le blocage automatique** des negat'ss (`BlocageNegatss::leverPour`) si ce compte n'est plus négatif ; un ZK posé à la main reste.

## Rechargement en ligne par HelloAsso (étape 7, 14/12/2026)

- **Compte Asso seulement** : jamais de CB sur le compte MP (règle 3). Le réglage « où va l'argent » est donc l'**organisation HelloAsso** qui encaisse (`helloasso.organisation`, avec ses identifiants d'API), pas le choix Asso/MP.
- **API Checkout de HelloAsso** (v5, OAuth2 `client_credentials`) : MyTBK fixe le montant, ouvre un « checkout intent » avec notre référence (uuid) en metadata, et envoie le PG sur le lien de HelloAsso (lien vérifié : https, domaine helloasso.com ou helloasso-sandbox.com). Aucun nom ni mail du PG n'est envoyé.
- **Rien n'est crédité sans relecture** : `RechargementsEnLigne::verifier` relit le paiement chez HelloAsso et exige notre référence, la même organisation, une commande avec un paiement `Authorized` d'au moins notre montant ; on crédite **notre** montant (la contribution volontaire HelloAsso ne compte pas). Trois déclencheurs : retour du payeur, notification, tâche planifiée toutes les 5 minutes.
- **Notification** (`POST /helloasso/notification`) : sans CSRF, débit limité, taille bornée ; IP et signature HMAC-SHA256 (`x-ha-signature`) vérifiées **si** les réglages sont remplis (HelloAsso ne donne la clé de signature qu'aux partenaires, et le filtre IP dépend du proxy) ; dans tous les cas son contenu n'est jamais cru.
- **Un paiement = un crédit** : ligne verrouillée pendant le crédit, mouvement avec l'uuid de la ligne (le Journal ignore un uuid déjà vu), colonnes uniques `checkout_intent_id`, `commande_helloasso_id`, `mouvement_id`.
- **Mouvement** : `RechargeCb`, canal `Prestataire`, motif « HelloAsso : commande n° … » (rapprochement avec les versements HelloAsso).
- **Secrets d'API chiffrés** : nouveau drapeau `chiffre` des réglages (chiffrés avec APP_KEY, jamais renvoyés à l'écran, historique « *** », pas de « Rétablir »). Le jeton OAuth est gardé chiffré en cache.
- **Abus** : `rechargement.en_ligne_essais_par_heure` paiements commencés par PG et par heure ; bornes `rechargement.en_ligne_min/max_centimes`.
- **Pas fait** : remboursement automatique (le trésorier rembourse chez HelloAsso puis ajuste), bouton « Recharger » sur l'accueil (l'accueil est retouché par le chantier affichage ; l'entrée est dans le menu).

## QR code HelloAsso à la caisse (étape 7, 14/12/2026)

- **Solution temporaire** à la place d'un terminal SumUp (reporté) : en mode service, la caisse d'un bar du compte **Asso** affiche un bouton « Recharger » (réglage `rechargement.qr_caisse_actif`, 0 par défaut, et rechargement en ligne ouvert). Le serveur choisit le client et le montant, l'écran `service/caisse/recharger-qr` affiche le QR code du lien HelloAsso, le client paie sur son téléphone, l'écran relit le paiement toutes les 4 s et affiche « Payé » quand le compte est crédité. Mêmes garanties que le rechargement en ligne (relecture chez HelloAsso, un paiement = un crédit) ; le mouvement est au nom du serveur, motif « … (QR code en caisse) ».
- Pas sur le PC du bar en mode kiosque pour l'instant (PIN à chaque action) : seulement la caisse en mode service.
- **Dépendance ajoutée : `bacon/bacon-qr-code`** (QR code en SVG, côté serveur). C'est la bibliothèque qu'utilise Laravel Fortify pour la double authentification : courante, maintenue, sans JavaScript.

## Exports compta : les rechargements à part (14/12/2026)

- Nouvelle source « Rechargements » dans Exports compta : types `RechargeCb`, `ApproEspeces`, `ApproCheque`, `ApproVirement` (tous canaux) et leurs annulations ; bilan **par moyen** (HelloAsso, CB harpag's, liquide, liquide au bar, chèque, virement), une annulation comptant pour le moyen qu'elle annule.
- La CB encaissée par les harpag's (canal `Harpags`) est **sortie des buquages harpag's** : sinon son crédit comptait comme une « annulation » dans le bilan par service. « Bars + harpag's » ne contient pas les rechargements (ce ne sont pas des ventes).

## Heures affichées et heures de règle à l'heure de l'école (14/12)

- Le serveur et la base restent en UTC. Tout ce qui s'affiche (écrans, exports compta, messages) passe par `Horloge::afficher` (Europe/Paris par le réglage `amphis.fuseau`) ; un test interdit `->format('… H:i')` direct dans les vues.
- Les heures de règle se lisent aussi en heure de l'école : fin de soirée (zockage), blocage et rappel des negat'ss, nouveau jour des commandes.
- Les bornes de jour aussi (14/12, validé par Adrien) : « du 15 au 15 » ou « aujourd'hui » veut dire du 15 à 00 h au 15 à 23 h 59 à Paris, converti en UTC pour interroger la base : `Horloge::debutDuJour`, `Horloge::finDuJour`, `Horloge::aujourdhui`. Concerne les exports compta, les stats du bar (dont les fûts) et les ventes et le plafond du jour du micromarché.


## Recherche d'un PG : une seule règle, la fam's exacte d'abord (14/12/2026)

- **Une seule recherche** pour toutes les barres (caisse, commandes burger, rechargement, annuaire, comptes, harpag's, rôles, sans alcool, carte bleue) : `App\Domaines\Annuaire\RecherchePg`, appelée par `Pg::recherche()`.
- **Un numéro seul est une fam's** : s'il existe un PG avec la fam's 93 (dans la liste déjà filtrée de la barre), on ne montre que lui, ou un PG par prom's si plusieurs prom's ont la fam's 93. Le 193, le 930 ou la prom's 93 ne sortent que si personne n'a la fam's 93 (demande d'Adrien).
- **Fam's doubles** : « 36 » trouve « 35-36 » ; « 35-36 » tapé en entier ne trouve que cette fam's. Les espaces autour du tiret sont ignorés.
- **Avec d'autres mots**, un numéro est une fam's ou une prom's exacte : « 93 224 » et « 93 Cl224 » visent la fam's 93 de la prom's 224.
- **Un seul chiffre suffit** pour lancer la recherche (les fam's 1 à 9 existent) ; sinon deux caractères (`RecherchePg::assezLongue`).

## Changer son adresse mail (14/12/2026)

- Depuis Mon compte, le PG donne la nouvelle adresse **et son mot de passe**. L'adresse du compte ne change qu'après clic sur le lien signé reçu à la **nouvelle** adresse (valable 60 min, PG connecté, jeton gardé en empreinte). L'**ancienne** adresse est prévenue à la demande puis au changement ; ses liens « mot de passe oublié » sont supprimés. 5 essais par heure et par PG. Une adresse déjà prise donne un message neutre (on ne révèle pas qui a un compte).


## Mails du test et de la prod : relais OVH de l'I-Resam (14/12/2026)

- Les mails du test et de la prod partent par le relais OVH de l'I-Resam (`smtp.mail.ovh.net`, port 587, STARTTLS), compte `no-reply@i-resam.net`, comme l'ancien site.
- L'expéditeur est le compte authentifié (OVH refuse un autre expéditeur). Le mot de passe SMTP reste uniquement dans le `.env` du serveur (dépôt public). Guide : `docs/guides/envoyer-des-mails.md`.

- **Migration : annuaire de MyTBK et fûts du foy's** (14/12/2026, demande d'Adrien, avant la bascule) : `mytbk:migrer-buqueur` reprend en option l'annuaire (`--annuaire=`) et les fûts (`--foys=`). Les boquettes deviennent des rôles sans droit et les boul'ss des niveaux (décision de l'annuaire du 12/12) ; une personne est retrouvée par buque + fam's parmi les PG repris, et **jamais créée** si elle est introuvable ou ambiguë (un annuaire ne crée pas de compte) ; téléphone, prénom et nom ne remplissent que des champs vides. Les fûts du foy's deviennent des articles de stock avec un stock initial d'un seul mouvement d'inventaire (l'historique des percussions n'est pas repris) ; la couleur et le lien conso → fût passent sur la conso du bar de même nom. L'ancienne appli des fûts est lue par une connexion `buqueur_foys`, jamais écrite.

## Notifications dans le site, mail en option (14/12/2026)

- Les notifications (réponse à une contestation, réservation d'amphi, buquage de harpag's, contestation à traiter, compte en négatif) sont enregistrées (table `notifications`) et s'affichent en haut de l'accueil (`Livewire\Notifications\Bandeau`, un cadre par notification avec « Voir » et « Effacer » sur une ligne ; « Effacer » la marque lue). Conforme au § 7.5 : sans mail ni SMS par défaut.
- Le mail devient un choix du PG (Mon compte > Notifications, `pg.notifications_mail`, désactivé par défaut) : `Pg::canauxDeNotification()`. Les mails de sécurité (changement d'adresse, mot de passe oublié, bienvenue) restent toujours des mails.
- Reste à faire : notifications poussées de l'appli web installable (clés VAPID, service worker), puis les messages encore absents (recharge créditée, commande prête, nouveau sondage…).
## Envoyer de l'argent à un autre PG (14/12/2026)

- Conception § 3.9 (validée en décembre) : **même compte seulement** (Asso vers Asso, MP vers MP), **jamais de négatif** (le découvert ne compte pas), **pas de plafond**, motif facultatif, **pas d'annulation par l'expéditeur** : le trésorier de l'entité annule en contre-écriture, si le destinataire est d'accord (motif obligatoire, refusé si le destinataire passerait sous le découvert).
- **Confirmation en deux temps** : on relit (destinataire, montant, solde restant), puis on tape son **mot de passe**. 5 mots de passe faux = envoi bloqué 15 min (réglages `argent.envoi_essais_mot_de_passe`, `argent.envoi_blocage_minutes`).
- **Refusé** : expéditeur ZK, désactivé ou en mode absence ; destinataire désactivé, archivé ou anonymisé. Un destinataire ZK **peut** recevoir (ça l'aide à sortir du négatif ; un blocage negat'ss tombe tout de suite).
- **L'argent** : `Journal::envoyer` écrit le débit, le crédit et la ligne `envois` dans **une seule transaction**, verrouille les deux soldes dans l'ordre des numéros de PG (pas d'interblocage entre deux envois croisés), et un même identifiant d'opération n'envoie qu'une fois (double clic). Les mouvements ne nomment personne (« Envoi à un autre PG ») : les noms et le motif sont dans `envois`, dont le motif s'efface à l'anonymisation.
- **Alerte** (§ 3.10) : un envoi du même montant qu'une recharge faite moins d'une heure avant est marqué « à vérifier » et sort en tête chez le trésorier (`argent.envoi_alerte_minutes`, 0 = jamais).
- **Module** `modules.envois` (allumé par défaut). Pas encore de notification au destinataire hors de MyTBK : l'envoi apparaît dans ses derniers mouvements (« Reçu de … »).

## Buquage libre des trésoriers (14/12/2026, § 4.1, § 2.1 bis, demande d'Adrien)

- Nouvelle permission **`BuquageLibre`** (section Argent), **non délégable** par un chef² : seul un admin la donne, comme `Tresorerie`. `Tresorerie` seule ne suffit pas.
- Montant et description libres, **motif obligatoire**, **débit ou crédit** (un crédit sert à rendre un trop-perçu). Le PG voit « description (motif : …) » dans son historique.
- Sur le compte de **l'entité du rôle** seulement (Asso ou MP) ; un rôle lié à aucune entité (I-Resam) choisit le compte. Jamais sur son propre compte.
- Plafond réglable `argent.buquage_libre_max_centimes` (200 € par défaut). Découvert et mode absence s'appliquent comme pour une conso ; un compte anonymisé est refusé.
- **Compte archivé** (31/12, choix d'Adrien) : le buquage libre le solde sans le réactiver, seulement vers zéro, sans le dépasser (bouton « Solder » dans « Comptes des PG »).
- Type de mouvement `buquage_libre`, canal `tresorerie`, au nom de l'auteur, noté dans l'historique (`argent.buquage_libre`). Annulation par contre-écriture avec motif (`argent.buquage_libre_annule`), par toute personne qui a la permission sur ce compte.
- Différent de « Buquer pour un service » (harpag's) : pas de service rattaché, pas de liste de services autorisés, crédit possible, motif toujours obligatoire.
- Exports compta : source à part « Buquages libres », avec un bilan débits / crédits (comme les rechargements, hors du bilan par service).


## Annonces : normales à l'accueil, importantes à la connexion (14/12/2026)

- **Une permission** « Publier des annonces » (`PublierAnnonce`, section Vie de l'école, délégable), plus l'admin. Pas de validation à deux : le bureau publie directement, chaque geste se défait (retirer ↔ remettre en ligne ; on ne supprime que ce qui n'est pas en ligne).
- **Normale** : sur l'accueil (3 au plus, les importantes d'abord) et dans la page « Annonces ». **Importante** : en plus, page `annonces/a-lire` à la prochaine page ouverte (middleware `AnnoncesLues`, même idée que la charte), « J'ai lu » une fois par PG. Elle reste ensuite à l'accueil. On ne l'impose jamais à la caisse ni au service burger (un bar en plein service n'est pas interrompu), ni à un envoi de formulaire.
- **Images en carrousel** : une image à la fois, on glisse, flèches et points, pas de défilement automatique (WCAG 2.2.2). Les annonces s'empilent, ce sont les images d'une annonce qui défilent.
- **Sécurité des images** : types lus dans le contenu (JPEG, PNG, WebP ; ni SVG, ni GIF, ni PDF), puis décodées et ré-encodées en WebP (disparition des métadonnées GPS, des fichiers « truqués »), réduites à `annonces.largeur_max_px`, 30 mégapixels au plus, nom tiré au hasard, gardées hors du dossier public et servies par `AnnonceImageController` (connecté, annonce en ligne, ou droit de gérer ; en-têtes `nosniff` et CSP `sandbox`). Pas de nouvelle bibliothèque : GD, déjà dans PHP.
- **Texte** : Markdown simple (gras, listes, liens) sans HTML saisi et sans lien `javascript:` (`Str::markdown`, `html_input: strip`).
- **Qui a lu** est une donnée personnelle (export, anonymisation, purge 12 mois après la fin). Ceux qui gèrent voient « lue par N sur M », pas les noms.

## Repro : la grille de prix fabrique de vraies consos (14/12/2026)

- Chaque ligne de la grille (format × couleur × recto/verso, plus les 3 options) est une conso (`Produit`) du bar, créée et mise à jour par `Repro::fixerPrix`. Le Repro rapide de la caisse ajoute « quantité × conso » au panier : l'argent passe par `Buqueur` puis `Journal`, comme toute vente, sans nouveau type de mouvement.
- Le prix est celui d'**une feuille** (une feuille recto-verso compte pour une) ; les options sont à la pièce. Prix à 0 ou vide = ligne non vendue (conso masquée, jamais supprimée : l'historique des buquages la garde).
- Le zident règle les prix dans « Prix du Repro » (`service/repro`, permission « gérer les consos »). Depuis le 27/12/2026, le Repro s’active bar par bar (`pians.repro`, éteint par défaut, `admin/pians`) : seul le zapointe l’a au départ. L’éteindre n’efface ni prix ni conso, il les retire seulement de la vente.

## Thème « Noël » : un thème = des jetons, choisi dans Apparence (14/12/2026)

- Le thème est un réglage de l'appareil (navigateur), pas une colonne : comme la taille du texte et les animations, aucune donnée de plus sur la personne (RGPD inchangé). Pas activé tout seul en décembre : le PG choisit.
- Il ne redéfinit que des jetons `--mytbk-*` (`resources/css/theme-noel.css`), jamais de couleur en dur dans les écrans. Le décor est fait maison, sans bibliothèque ni image téléchargée : du CSS (guirlande, neige, bonnets) et deux dessins SVG rangés dans `components/decor-noel` (traîneau et rennes, paysage au pied de la page), posés une fois dans le layout et cachés hors du thème.
- Le décor ne doit jamais gêner : aucun clic reçu, aucun texte recouvert, que des `transform` et des `opacity` (téléphone), tout mouvement arrêté par « Animations réduites ». Le traîneau passe toutes les 48 s à heure fixe plutôt qu'à chaque page, pour rester une surprise et non une distraction.
- Rien sur la caisse ni en mode service : seules les couleurs changent. Contrastes AA vérifiés par test.

- **Accueil personnalisable** (14/12/2026, demande d'Adrien) : chaque PG choisit des raccourcis (Tuysse, Qveur, Mes buquages…) et peut cacher des blocs (total consommé, derniers mouvements, exance, rôles) depuis Mon compte > Mon accueil. Préférences en colonnes JSON de `pg`, effacées à l'anonymisation ; un raccourci ne donne jamais un droit (il disparaît si le module est éteint ou le droit retiré) ; les alertes, annonces et sondages à voter ne se cachent pas. Par défaut rien ne change. Le 28/12, « Recharger mon compte » et « Envoyer à un PG » quittent la liste des raccourcis : ces boutons sont déjà fixes sous les soldes (retour d'Adrien : redondant).
## Payer une conso sans compte par QR code (14/12/2026)

- **Besoin** : faire payer à la conso quelqu'un qui n'a pas de compte, rarement, sans alourdir la caisse. Placement discret : lien « Pas de compte ? Payer une conso par QR code » sur la page du QR code en caisse (`service/caisse/payer-qr`), même réglage et mêmes droits que ce QR code (bar du compte Asso, mode service, permission de buquer).
- **L'argent reste dans le Journal** (règle 2) : le paiement HelloAsso crédite un compte technique, le **client de passage** (`ClientDePassage`, état « archivé » pour qu'il n'apparaisse dans aucune liste, pas de mot de passe, pas de donnée personnelle), puis le panier est buqué sur ce compte avec le `Buqueur` habituel (stock, exports compta, annulation par contre-écriture). Le solde du client de passage doit rester à zéro.
- **Le total est recalculé côté serveur** aux prix du bar ; le buquage reprend un uuid dérivé du paiement, donc relire le paiement ne buque jamais deux fois. Si la caisse refuse après paiement (serveur sans droit, conso retirée), l'argent reste sur le client de passage et `rechargement.passage_non_buque` est noté dans l'historique ; l'écran le dit au serveur.
- Pas de minimum de montant propre au site (HelloAsso peut en imposer un) ; maximum = `rechargement.en_ligne_max_centimes` et `caisse.montant_max_centimes`. Pas de contrôle d'alcool ni de sondage obligatoire pour ce client.


- **Bouton « Recharger mon compte » à l'accueil** (14/12/2026, demande d'Adrien) : affiché à côté d'« Envoyer à un PG » quand le rechargement en ligne est ouvert, **masqué** (pas grisé : alléger l'accueil, précisé par Adrien) quand le solde Asso dépasse `rechargement.bouton_accueil_max_centimes` (40 € par défaut). La page `recharger` reste ouverte à tous ; un PG sans compte Asso n'a pas le bouton.
## Appli web installable (14/12/2026, § 7.5, demande d'Adrien)

- **Une appli web installable, pas d'appli dans les stores** : le même site s'installe sur Android (Chrome), iPhone (Safari, « Sur l'écran d'accueil ») et Windows (Edge, Chrome), avec son icône et en plein écran. App Store, Play Store et Microsoft Store écartés par Adrien : trop lourds à entretenir pour une asso reprise chaque année.
- **Manifeste statique** `public/manifest.json` (en `.json` : le serveur de test envoyait un `.webmanifest` comme fichier à télécharger ; départ `/accueil`, `standalone`) et icônes dans `public/icones/` (192, 512 et « masquable » pour Android, fond blanc et barre I-Resam). Aucune dépendance ajoutée.
- **Service worker minimal** `public/sw.js` : il ne met en cache que `public/hors-ligne.html` (« Pas de réseau »). **Aucune page n'est mise en cache** : un solde ou un buquage vient toujours du serveur, et une mise en ligne n'affiche jamais une vieille version. Changer le fichier = monter `VERSION`.
- **« Tirer pour actualiser » refait en JS** (`resources/js/appli.js`) : l'appli installée n'a plus la barre du navigateur, et l'iPhone n'y propose pas ce geste. Plutôt que de vérifier page par page que tout se met à jour seul, le geste marche sur toutes les pages, sauf la caisse (un panier en cours serait perdu) et ce qui porte `data-sans-rafraichir`.
- **« Rester connecté » coché par défaut** à la connexion (Adrien) : sinon l'appli redemande le mot de passe dès que la session de 2 h expire.
- **Encart « Appli MyTBK »** dans Mon compte (`<x-installer-appli />`) : bouton « Installer l'appli » quand le navigateur sait le faire (Android, Windows), explication en 3 étapes sur iPhone.
- **Icône « Installer l'appli » dans l'en-tête du téléphone** (31/12/2026) : à côté du compte, elle ouvre un tuto en images (`aide/installer`). L'encart de Mon compte était trop caché. Absente dans l'appli installée et en mode service.
- **Suite (étape 2)** : notifications poussées (clés VAPID, abonnements par appareil, canal ajouté à `Pg::canauxDeNotification()`). Sur iPhone, elles n'existent que dans l'appli installée.

## Notifications poussées (14/12/2026, § 7.5, étape 2 de l'appli installable)

- **Paquet `laravel-notification-channels/webpush`** (dépendance ajoutée, règle 13) : le canal de notification Laravel standard pour le Web Push, avec sa table `push_subscriptions` (une ligne par appareil) et la commande `webpush:vapid`. Écrire le chiffrement Web Push nous-mêmes serait une astuce dangereuse.
- **Le push s'ajoute, il ne remplace rien** : le bandeau d'accueil reste, le mail reste en option. `Pg::canauxDeNotification()` ajoute le push s'il y a au moins un appareil abonné et que le serveur a ses clés. Les 5 notifications existantes partent donc en push sans autre changement (trait `EnvoiParPush`, même titre, texte et lien que le bandeau). La conception prévoyait « pas de mail » : le mail en option (PR 110) est gardé pour ceux qui n'installent pas l'appli.
- **Appareil par appareil**, activé par le PG dans Mon compte (jamais automatiquement ; sur iPhone la demande doit partir d'un appui, et seulement dans l'appli installée).
- **Clés VAPID dans le `.env` du serveur**, jamais dans le dépôt ; sans clés, le push est éteint et invisible. Une notification non distribuée est abandonnée après un jour.
- Donnée personnelle : export (service et date, pas les clés) et effacement à l'anonymisation.

## Mesure d'usage anonyme (14/12/2026)

- **Un compteur maison, pas d'outil extérieur** (pas de Matomo, pas de Google Analytics) : plus léger, rien ne sort du serveur de l'asso, pas de bandeau cookies. Aucune dépendance ajoutée.
- **Anonyme par construction** : la table `usage_compteurs` n'a que le jour, le type (page, clic, choix), une clé et un total. Pas de PG, de session, d'IP ni d'heure précise : ce n'est pas une donnée personnelle, donc rien dans l'export ni l'anonymisation.
- On compte : les pages ouvertes par un PG connecté (nom de route), les clics sur le menu et sur les raccourcis de l'accueil (`data-stat`), les raccourcis ajoutés et blocs cachés dans Mon accueil. Pas la caisse en détail, pas les montants.
- Limites : 300 clés de clic différentes par jour ; clés en minuscules sans espace ; réglages `usage.actif` (0 = coupé) et `usage.conservation_jours` (400). Écran admin « Usage du site » (droit `reglages-avances`).

## Les messages du § 7.5 et le choix par famille (14/12/2026, demande d'Adrien)

- **Chacun choisit ce qu'il reçoit** (Adrien : « que chacun puisse activer et désactiver ce qu'il veut ») : 7 familles (`TypeNotification` : mon compte, recharges, envois reçus, commandes, sondages, amphis, contestations), toutes cochées par défaut dans Mon compte › Notifications. Une famille décochée ne part **nulle part** (ni bandeau, ni mail, ni push). On garde la liste des familles coupées (`pg.notifications_coupees`) : une famille ajoutée plus tard est donc reçue par défaut. Les alertes de l'accueil (négatif, vote manquant) et les mails de sécurité ne dépendent pas de ce choix.
- **Messages ajoutés** : compte rechargé (à l'ancienne, en ligne, QR en caisse ; pas pour le client de passage), compte bloqué (ZK) puis débloqué, envoi reçu, commande prête, nouveau sondage (aux PG visés), rappel 24 h avant la clôture et conso bloquée après un sondage obligatoire (aux non-votants non dispensés, une seule fois chacun, commande `mytbk:rappeler-sondages` toutes les 15 min ; seulement les sondages clos depuis moins d'un jour, pour ne pas envoyer de vieux messages à la mise en ligne).
- **Pas encore fait** : la relance pour un justificatif de carte bleue (aucune règle de relance n'existe encore côté carte bleue : à définir avec les harpag's).
- Un avis part **après la fin de la transaction** (`afterCommit`) : jamais pour une opération annulée.

## Rien ne dépasse de l'écran : contrôle dans un navigateur (14/12/2026, demande d'Adrien)

- Les débordements revenaient page après page (grandes tailles de texte sur téléphone). **On retire les causes dans `app.css`** (boutons qui passent à la ligne, blocs qui rétrécissent, mots longs coupés) au lieu de corriger chaque écran.
- **Un vrai navigateur dans la CI** (`tests/navigateur/debordements.mjs`, tâche « debordements ») mesure toutes les pages en 360 et 320 px, dans les trois tailles de texte, avec chaque compte de démo. Une PR qui fait dépasser une page ne passe pas. Les tests PHP ne peuvent pas voir une mise en page : c'est la seule façon de le garantir.
- **Dépendance ajoutée : `playwright`** (développement seulement, jamais chargée par le site). C'est l'outil standard pour piloter un navigateur ; rien d'autre n'en dépend.
- Les règles par défaut (`min-width: 0`) sont dans la couche « base » : une classe posée dans un écran (`min-w-40`) garde le dernier mot. Celles qui doivent battre les classes de Flux (`whitespace-nowrap`, hauteur fixe des boutons) sont hors couche.

## Une image sur les tuiles de caisse (21/12/2026, demande d'Adrien)

- **Une image par conso, facultative** (le logo d'une bière, la photo d'un snack), choisie dans la fiche de la conso par qui a « gérer les consos ». Elle s'ajoute à la couleur, au raccourci et au favori ; rien ne change pour une tuile sans image.
- **Sur la tuile** : l'image est à droite, centrée, jamais déformée ; le nom garde deux lignes à gauche, la quantité du panier se pose sur le coin de l'image. Toutes les tuiles gardent la même taille (la grille de la caisse ne bouge pas). Même affichage au service burger.
- **Même sécurité que les annonces, code commun** : le contrôle et le ré-encodage sont sortis de `ImagesAnnonce` vers `App\Domaines\Images\NettoyageImage`, utilisé par les annonces et par `Caisse\ImagesConso` (type lu dans le contenu, JPEG/PNG/WebP, ré-encodage WebP, métadonnées retirées, nom tiré au hasard, hors du dossier public). Une tuile est petite : l'image est réduite à `consos.image_cote_max_px` (256 px), quelques Ko.
- **Qui la voit** : un PG connecté ou un PC enregistré comme caisse (`ConsoImageController`). Un logo de bière n'a rien de secret, mais le fichier ne devient pas public pour autant. L'adresse porte une version qui change avec l'image : le navigateur la garde une semaine sans jamais montrer l'ancienne.
- **Une colonne `produits.image`**, pas de table : une seule image par conso. L'ancien fichier est effacé quand on la remplace ou la retire. Ce n'est pas une donnée sur une personne (rien au registre RGPD).

## Des tutos en PDF, un par parcours (21/12/2026, demande d'Adrien)

- **Un PDF court et visuel par geste** (« Servir au bar », « Rentrer du stock », « Modifier une conso »…) : des captures, ce qu'il faut toucher entouré, une phrase par étape, puis « Les petits plus » en plus petit (le détail du panier, les raccourcis), « À retenir » et « Si ça coince ».
- **On y arrive par la bulle « i »** à côté du titre d'une page (`<x-info tuto="…">`), et par l'entrée « Tutos » du menu (page Aide, les tutos par famille).
- **Chacun ne voit que les tutos de ses rôles** (22/12/2026, choix d'Adrien : « pas de curieux ici », donc pas de bouton « Voir tous les tutos »). Chaque parcours dit pour qui il est (`droits` : des permissions, ou `chef` pour les chef²) ; sans droits, il est pour tout PG. La même règle (`Tutos::visiblePar`) sert à la page Aide, à la bulle « i » et au téléchargement, qui répond « introuvable » aux autres. Un admin iresam voit tout.
- **Les PDF ne se font pas à la main.** Un tuto est un fichier d'étapes (`docs/tutos/parcours`) ; `docs/tutos/generer.mjs` rejoue le parcours dans un vrai navigateur sur le site de démo, prend les captures et imprime le PDF. Une page change : on relance le script. C'est le navigateur qui fait le PDF : **aucune bibliothèque PDF ajoutée** (Playwright est déjà là pour le contrôle des débordements).
- **Les PDF sont dans le dépôt** (`resources/tutos`, environ 300 Ko chacun), hors du dossier public : le serveur n'a ni navigateur ni Node, il ne peut pas les fabriquer. Captures en JPEG à 1,5× pour rester légers.
- **`TutosSeeder` à part** : il « branche » HelloAsso avec des identifiants inventés pour montrer les pages de rechargement. Il n'est pas dans `DatabaseSeeder`, pour que le site de test ne propose pas un rechargement qui ne mène nulle part.

## Page « Ressources » et Vcards dans l'annuaire (21/12/2026)

- **La page Qveur s'affiche « Ressources »** : elle contient aussi les films, le Cloud et les polices. L'adresse (`/qveur`), les réglages et la permission `voir_qveur` ne changent pas.
- **Pensée pour le téléphone** : un appui copie le mot de passe, placé avant le lien à ouvrir. Les phrases de présentation sont retirées.
- **Les Vcards quittent cette page pour l'annuaire**, renommé « Annuaire & Vcard » : c'est là qu'on cherche un numéro. Le bouton « Ajouter Vcard à mes contacts » est le premier élément de la page, avant la recherche.
- **Les Vcards sont ouvertes à tout PG connecté**, comme l'annuaire (avant : permission `voir_qveur`). Un numéro masqué par son PG n'y est jamais. `voir_qveur` garde la page Ressources et les polices.

- **E-boutique du C-vis** (23/12/2026, demande d'Adrien) : domaine `Boutique`, catalogue propre (table `boutique_articles` : nom, prix, stock, image) plutôt que les consos du pian's : pas de recette ni de fût, un stock en nombre d'articles. Paiement au moment de la commande (buquage, canal `mytbk`), annulation = contre-écriture + stock remis ; la livraison est indiquée après coup (date estimée + lieu, l'acheteur est notifié). Acheter = permission `AcheterALaBoutique` (un rôle la donne), gérer = `GererBoutique` sur le rôle du C-vis. Un pian's tient l'e-boutique via `pians.boutique` (bouton dans `admin/pians`). Module `modules.boutique`, plafond `boutique.montant_max_centimes`. Le lien « Envoyer à un PG » quitte le menu latéral : on y accède depuis « Recharger mon compte ».

## Ma biaude en 3D (23/12/2026)

- **Une page depuis Ressources** (`qveur/biaude`, même permission `voir_qveur`) pour personnaliser sa biaude : moutarde (préremplie avec la buque et la fam's du PG), zados, col de prom's, rallonge. Pas de nouvelle permission ni de nouveau module.
- **Modèle 3D, images d'exemple et polices hors du dépôt** : il est public, le modèle est acheté, Bronco est « usage personnel », Forte est à Microsoft. Ils se déposent dans `storage/app/private/biaude` (guide `installer-la-biaude-3d.md`) et ne sont servis qu'aux PG qui ont le droit. Sans eux, la page le dit ou s'en passe.
- **Dépôt des fichiers depuis le site** (23/12/2026, demande d'Adrien) : écran admin `admin/biaude` (droit `reglages-avances`) pour déposer le modèle, les images d'exemple et les polices, au lieu de les copier sur le serveur. Le contenu est contrôlé (modèle = `glTF`, polices = TrueType/OpenType, images ré-encodées en WebP par `NettoyageImage`), jamais le nom envoyé ; les fichiers restent hors du public. Les images d'exemple sont donc des `.webp`. Le modèle (≈ 2,3 Mo) dépasse l'`upload_max_filesize` d'origine de PHP (2M) : la VM prévue le monte à 20M.
- **Apparences enregistrées sur le compte** (23/12/2026, demande d'Adrien ; avant : navigateur seulement) : tables `biaude_apparences` (réglages en JSON) et `biaude_images`, images passées par `NettoyageImage` puis écrites hors du public, vues par leur propriétaire seul. Une apparence suit donc le PG d'un appareil à l'autre. Plafonds en réglages (`biaude.apparences_max`, `biaude.taille_max_mo`). Les **polices importées** restent dans le navigateur (licence inconnue, rien à stocker) : une apparence qui en citait une s'affiche avec la police libre par défaut. Les apparences d'avant (IndexedDB) se reprennent d'un bouton « Reprendre sur mon compte », puis disparaissent de l'appareil. Le dessin et la 3D restent dans le navigateur.
- **Fanals, bande, manches, poches, patchs et pins** (23/12/2026) : ajoutés à l'outil, avec le zoom sur la pièce choisie et « Réinitialiser » (biaude toute grise, deux appuis). Les options d'une apparence sont un JSON contrôlé et rangé par `OptionsBiaude` : rien d'autre n'entre en base. Une apparence d'avant s'affiche sans ces options.
- **Aucune bande par défaut** : le site ne connaît pas la région d'un PG et ne la devine pas. Les couleurs des 32 bandes viennent du carnet ; celles des Gones (troisième couleur en liseré) et des Dauphin's (points verts) sont à confirmer dans `Bandes`.
- **Blasons** : celui de Paris (Matoüs et Piaf's) est dessiné dans le code. Vingt-six autres sont des dessins de Wikimedia Commons (domaine public, CC BY ou CC BY-SA), gardés tels quels dans `resources/blasons` avec leur auteur et leur licence ; la page affiche ce crédit. Une bande qui couvre plusieurs départements prend le blason de sa région quand il existe ; ceux des Chtim's (Nord-Pas-de-Calais) et des Rap's (Pyrénées-Atlantiques) sont à confirmer dans `Blasons`. Outrem's, Zorient's, PECOS et DZ n'ont pas de blason commun : la poche est noire et le PG peut importer l'image.
- **Remplir le gris** (23/12/2026) : sept zones (dépucelage, côtés du dos, pectoraux, devant bas) prennent une couleur ou une image, de couture à couture. Chaque zone est le tissu du panneau lui-même, recoupé : elle suit les plis et ne laisse pas de liseré gris. Une image par zone au plus, comptée dans les 20 images d'une apparence.
- **Manche dépliée** (23/12/2026) : le patron de la manche, vu de l'extérieur, pour y poser des images (`biaude.posees_max` par manche).
- **Galons** (23/12/2026) : petites bandes le long des coutures, en épaulettes ou à la hauteur choisie. Rubans et drapeaux sont dessinés par le code (`rubans.js`, `drapeaux.js`) : aucune image à créditer. Plafond en réglage (`biaude.galons_max`). On écrit « fanals » à l'écran ; la clé `fanaux` reste dans les apparences déjà enregistrées.
- **Icône des fanals hors du dépôt** (23/12/2026) : c'est un logo, sa licence n'est pas connue. Elle se dépose comme les images d'exemple (`admin/biaude`) ; sans elle, le bouton garde une pastille noire.
- **3D dessinée à la demande** (23/12/2026) : `scene.js` ne redessine que si la vue ou la biaude a changé, ne recalcule les ombres que si elle tourne, et cherche la pièce survolée une fois par image au plus. Au repos, la page n'occupe plus la carte graphique. Toute action qui change la biaude doit appeler `redessiner`.
- **« Ma Biaude » suit le style du site** (23/12/2026) : nouveau nom de la page. Elle avait reçu son propre style (bleu nuit et doré, jetons `--mytbk-…` redéfinis dans `biaude.css`) ; Adrien a choisi de garder nos règles, donc elle reprend les jetons du site (clair, sombre, thème de Noël, taille du texte). Seul le décor de la scène (ciel bleu clair en mode clair, bleu nuit en mode sombre, choix d'Adrien du 26/12) et les vraies couleurs de tissu restent en dur, comme les pastilles. Un test interdit de redéfinir `--mytbk-…` dans `biaude.css`.
- **20 images par apparence** (`biaude.images_max`) : PHP refuse plus de 20 fichiers par envoi. Les images des nouvelles pièces sont réduites à 1024 px dans le navigateur avant l'envoi. Patchs et tranches de manche ont aussi leur plafond (`biaude.patchs_max`, `biaude.tranches_max`).
- **Montrer sa biaude** (25/12/2026) : par un **lien** (adresse secrète, `biaude.liens_max` par PG) ou au **Zagrisoscope** (module `zagrisoscope`, une biaude par PG, accord coché et daté, retrait à tout moment). Un compte désactivé n'est plus montré, même par son adresse (il le redevient s'il est réactivé). Les deux montrent une **copie figée**, en lecture seule, aux seuls PG connectés qui ont `voir_qveur` : modifier sa biaude ne change pas ce qu'on montre, il faut « Mettre à jour ». Les copies sont des `biaude_apparences` d'un autre `genre`, donc mêmes contrôles et même effacement. « S'en inspirer » est un accord à part : il ne donne que les galons et les couleurs, jamais une image. Retrait par un autre : permission `ModererZagrisoscope`, notée dans l'historique.
- **Mannequin et abbaye faits maison** (25/12/2026) : le mannequin est calculé par `resources/biaude/mannequin.py` (à relancer pour le changer), le décor de l'abbaye est dessiné par le code. Aucune photo, aucun modèle ni aucune texture d'un tiers. Ils ne se téléchargent qu'en mode « Admirer ».
- **Vidéo, fiche PDF, broderie, fond retiré : tout dans le navigateur** (25/12/2026), sans bibliothèque : `MediaRecorder` pour la vidéo, PDF écrit à la main (`pdf.js`, comme la signature gadz), code QR par `CodeQr::points` (déjà là).
- **« Depuis une photo » : placement à la main** (25/12/2026). Dans l'outil d'origine, une IA peut lire la photo ; ici ce serait un service payant, avec une clé et des photos de personnes envoyées dehors. Non repris : à décider à part. Les photos ne quittent pas l'appareil.
- **Biaude d'exemple** (26/12/2026, demande de Leone 133 Cl225, l'auteur de l'outil) : qui n'a rien enregistré, ou choisit « Nouvelle biaude », part de la sienne (`ExempleBiaude`, ses images restent des fichiers du serveur). Sa buque est déjà créditée sur Ressources. Qui a enregistré une apparence retrouve la plus récente à l'ouverture. « Réinitialiser » donne toujours la biaude toute grise.
- **Quatre polices de plus** (25/12/2026), libres (OFL), pour le texte brodé : `@fontsource/great-vibes`, `oswald`, `pacifico`, `unifrakturmaguntia`.
- **Dépendances** : `three` (MIT, affichage 3D, version 0.128 fixée : les suivantes changent les couleurs et la lumière) et six polices libres `@fontsource/*` (OFL ou Apache), servies par le site et non par Google. Téléchargées seulement à l'ouverture de la page.

## Signature gadz (23/12/2026)

- **Une page depuis Ressources** (`qveur/signature`, permission `voir_qveur`), comme « Ma Biaude » : prom's à gauche, bande, boquette, buque, fam's, boul'ss et équerres, exportés en SVG, PNG ou PDF. Reprise des fonctions du générateur d'Echo 151 Cl225 (github.com/Heorty/generateur-signature-gadz), avec son accord (rapporté par Adrien) : le code est **réécrit** à notre façon, aucun fichier ni police n'est copié (le dépôt d'origine n'a pas de licence). Son nom est affiché, très discret, sous le bouton de la page Ressources ; celui de Leone 133 Cl225 l'est sous le bouton de la Biaude.
- **Prom's en lettres empilées** (au choix, demande d'Adrien) : une lettre droite sous l'autre, l'apostrophe sur une ligne peu haute ; la signature s'agrandit pour que la pile tienne entre les équerres. Le réglage est gardé dans le SVG exporté.
- **Tout dans le navigateur, aucune bibliothèque** : le SVG est dessiné par `resources/js/signature.js`, le PNG vient d'une toile à 300 dpi, le PDF est écrit à la main (`signature/pdf.js` : une page, une image JPEG ; le fond y est blanc). Le jsPDF du générateur d'origine n'est pas repris (règle 13). Rien n'est enregistré sur le serveur, donc rien de RGPD.
- **Polices** : Clun'sois et Zagoth sont celles déjà servies par `qveur.police` aux PG qui voient Ressources ; une police ajoutée par le PG reste dans son navigateur. Les polices utilisées sont incluses dans le SVG exporté.
- **Reprendre une signature** : le SVG exporté contient ses réglages (`<metadata>`) ; les réimporter les remet champ par champ (bornés, couleurs contrôlées). Un SVG sans réglages devient un motif derrière la signature. Une image importée n'est jamais recopiée dans la page, seulement posée par `<image href="data:…">`.

## Droits et réglages lus une fois par requête (24/12/2026)

- Chaque page relisait les mêmes rôles et réglages des dizaines à des centaines de fois. Ils sont maintenant gardés en mémoire **le temps d'une requête** (liaisons `scoped` : une requête web, une tâche de la file, une commande), jamais au-delà : un droit retiré ou un réglage changé vaut dès la requête suivante. Le cache de 60 s des réglages disparaît.
- Contrepartie : `roles`, `niveaux` et `membres_role` ne s'écrivent que par leurs modèles Eloquent, et `reglages` que par `Reglages::definir`. Un test qui ferait `Event::fake()` sans liste couperait le vidage de la mémoire.

## Caisse hors ligne et secours papier (26/12/2026, demande d'Adrien)

- **La vente sans réseau est gardée dans le navigateur** (IndexedDB, donc sur le disque : elle survit à une page fermée ou à un redémarrage), avec la demande de stockage protégé (`navigator.storage.persist`). Sur le PC de caisse (Chrome, Edge), elle s'ajoute aussi à un fichier CSV choisi, par exemple sur une clé USB.
- **Seulement sur une caisse déjà ouverte** : aucune page n'est mise en cache et le PIN n'est pas gardé sur le PC (3 chiffres se devinent). Chaque vente porte un jeton signé par le serveur qui dit qui servait (le dernier PIN tapé) ; sinon elle est enregistrée sans serveur.
- **Une copie des comptes** (buque, fam's, prom's, solde, refus) est gardée sur l'appareil pour trouver le client et contrôler solde et plafond. Elle expire (`caisse.hors_ligne_copie_heures`).
- **Plafond par personne pendant la coupure** (`caisse.hors_ligne_plafond_centimes`, 10 € par défaut) : les soldes affichés datent d'avant la coupure.
- **Au retour** : la boisson est servie, donc les refus de comptoir (ZK, désactivé, sondage, sans alcool) ne sont pas rejoués ; les règles d'argent du journal (découvert, mode absence) restent. Une vente refusée, ou dont le prix a changé, n'est jamais perdue : `ventes_hors_ligne`, écran « Secours de la caisse », où le zident ou le trésorier la buque ou la classe avec un motif.
- **Même identifiant que la demande en direct** : si le serveur avait reçu la vente et que seule la réponse s'est perdue, elle ne compte pas deux fois.
- **Secours papier** quand le PC est mort : fiche et feuille à imprimer, modèle CSV, import le lendemain avec l'heure réelle (`effectue_le`). L'alcoolémie estimée lit cette heure, pour qu'un import ne compte pas comme des verres bus aujourd'hui.


## Vitesse (27/12/2026, demande d'Adrien)

- **`livewire/blaze`** (paquet de l'équipe Livewire) : compile les composants Blade, ceux de Flux surtout, en fonctions PHP. Le rendu des pages courantes est 2 à 4 fois plus court côté serveur, et les 1 031 pages ouvertes avec les comptes de démo sont identiques avant et après (hors identifiants aléatoires). Aucun réglage : nos composants ne sont pas optimisés (le gain mesuré était nul). Pour le retirer : `composer remove livewire/blaze` puis `php artisan view:clear`.
- **Biaude et signature hors d'`app.js`** : chargées par leur seule page (`@vite` dans la vue). `app.js` passe de 143 à 40 ko pour toutes les autres.
- **Compression** : réglage nginx du serveur, gardé dans `deploiement/nginx-mytbk-compression.conf` et installé à la main.
- **En-tête `Server-Timing` hors prod** (`TempsServeur`) : la VM n'est pas accessible aux assistants, le site de test dit donc lui-même où passe le temps (démarrage, page, base, nombre de requêtes). Rien en prod.

## Comptes, historique et zk pour le trésorier (27/12/2026, demande d'Adrien)

- Pour faire au moins autant que les harpag's de l'ancien Buqueur, la permission « Trésorerie » ouvre « Comptes des PG » (tous les soldes, export, zk / dzk de plusieurs PG) et « Historique et annulations » (d'un PG, d'un bar ou de tout le compte). Aucune permission nouvelle.
- **Un zk bloquait les deux comptes** ; depuis le 28/12/2026 il ne bloque que le compte du trésorier (voir la fin de ce fichier).
- **Annuler** = toujours une contre-écriture, avec un motif, jamais sur son propre compte. Les règles de chaque domaine restent : un rechargement demande « Recharger à l'ancienne », un buquage libre « Buquage libre », un envoi s'annule dans « Envois entre PG », une commande en cours par son écran, un rechargement HelloAsso pas ici.
- **Listes de buquage** : elles passent même sous le découvert autorisé, avec un avertissement, comme avant. Le buquage pour un service à l'unité ou par fichier garde le découvert.
- La remise à zéro des soldes de l'ancien Buqueur n'est pas reprise (irréversible, contraire au journal).

## Rôles de départ et e-boutique ouverte à tous (27/12/2026, choix d'Adrien)

- **Les boquettes reprises de l'annuaire reçoivent leurs droits** (`RolesDeDepart`, pour l'instant par `mytbk:preparer-test`) : chef² (ou premier grade du bar) tout le bar, zident la caisse et le stock, harpag'ss de la boquette les stats et les dépenses, les autres grades la caisse. Les bars LR, BVKIN, MPKIN, Cerf et BZ sont écartés pour l'instant.
- **Un rôle qui a déjà des droits n'est jamais réécrit.**
- **L'e-boutique est ouverte à tout PG** (réglage `boutique.ouverte_a_tous`) : mettre 1 200 personnes dans un rôle « clients » aurait encombré l'annuaire.
- **Les harpag'ss et trésoriers sont passés en option à la commande**, jamais écrits dans le dépôt (public).


## Cluny d'abord dans les recherches de PG (27/12/2026, demande d'Adrien)

- Toute recherche de PG montre d'abord Cluny, de la prom's la plus récente à la plus ancienne, puis les autres tabagn's de la même façon. L'annuaire range les membres des rôles pareil. Le tabagn's est le réglage `annuaire.tbk_en_premier`.
- En caisse, à la recherche d'un nom, les clients servis dans l'heure et la buque exacte gardent la priorité **à l'intérieur** de Cluny, puis des autres.
- Les tableaux triés par solde ou par nom (comptes, negat'ss) gardent le tri choisi.

## Un rôle sans outil n'a pas de mode service (27/12/2026, demande d'Adrien)

- **Déduit des permissions du niveau** (`Permission::ouvreLeModeService`), sans case à cocher ni migration : un rôle qui ne donne que des accès côté PG (Ressources, Tuysse, e-boutique, sondages, annonces…) ou aucun droit ne propose ni mode service ni écran Outils.
- **Le chef² d'un tel rôle** à gestion déléguée le gère depuis le menu du mode PG (« Mes rôles »).

## KIN et Ai réunis sous le nom Ai (28/12/2026, demande d'Adrien)

- C'est le même campus : seul `pg.tbk` change, par une commande avec essai à blanc et retour en arrière (l'ancien nom est noté dans l'historique). Les comptes ne sont jamais fusionnés entre eux.
- Les imports et la création d'un compte rangent KIN dans Ai (`mytbk.tabagns_reunis`), pour qu'une nouvelle reprise de l'ancien Buqueur ne le recrée pas.

## Retours d'un testeur (28/12/2026)

- **Signature gadz** : la largeur et la hauteur demandées sont toujours respectées. Si le texte ne tient pas, il est réduit et la page dit de combien.
- **ZK ou dzk posé par un trésorier ou un admin** : le PG reçoit une notification (famille « compte »), avec le motif. Un PG qui bloque son propre compte n'en reçoit pas.
- **Un sondage publié puis annulé** reste consultable par les PG visés, pour que leur notification n'ouvre pas une page refusée.
- **Page refusée (403)** : un écran du site avec « Revenir en arrière » et « Aller à l'accueil », pour ne pas rester bloqué dans l'application installée.

## Changements demandés après les retours d'un testeur (28/12/2026, Adrien)

- **Sondage obligatoire** : les non-votants sont bloqués 30 minutes avant la clôture (réglage `sondages.blocage_avant_cloture_minutes`), et le restent ensuite.
- **Envoi entre PG** : l'expéditeur ou le destinataire peut le signaler au trésorier. Rien ne bouge : le trésorier annule ou classe.
- **Caisse** : les résultats montrent le tabagn's devant la prom's (« Cl225 »).
- **Amphis** : « Mes réservations » montre le titre du créneau qui passe juste avant, jamais un nom.
- **Biaude** : la valeur s'affiche à côté de chaque curseur, l'image d'un fanal se tourne, et les « bouts de manche » sont des pièces noires de 8 cm aux poignets (au choix, éteintes au départ).
- **Secours de la caisse** : la fiche imprimée liste les consos du bar et leurs prix du jour, le modèle CSV cite une de ces consos.
- **Rechargement en attente** : pendant les 15 minutes de validité du lien HelloAsso, le PG peut reprendre le paiement ; il peut aussi annuler la ligne (le paiement est d'abord relu chez HelloAsso).
- **Vocabulaire** : les textes du site disent « iresam » au lieu de « l'I-Resam » (les noms des services et du rôle ne changent pas).
- **Proposer une amélioration** : un PG écrit à iresam ou à un rôle qui a la permission « Recevoir les propositions » (à donner aux rôles voulus, ViZi par exemple). 5 envois par 24 h (réglage `propositions.max_par_jour`).
- **Propositions, rôle destinataire** : le Bur'ss reçoit la permission (aucun rôle « ViZi » dans l'annuaire repris). Carte asso : le bouton qui prête la carte dit « Prêter à … ».

## ZK Asso et ZK MP indépendants (28/12/2026, demande d'Adrien)

- **Le ZK se pose compte par compte** : un compte MP bloqué n'empêche plus de consommer dans un bar Asso, et inversement. Ce n'est plus un état du PG (`EtatCompte::Bloque` n'existe plus) mais deux colonnes de `pg`, `zk_asso` et `zk_mp`, chacune avec son motif. On lit avec `Pg::estZk($entite)`, on écrit seulement avec `GestionComptes::changerZk`.
- **Le compte qui compte est celui du bar** : caisse, copie hors ligne, burgers, micromarché, e-boutique, envoi entre PG et buquages des harpag's ne regardent que le ZK de leur entité.
- **Blocage automatique des negat'ss** : posé et levé séparément. Recharger l'Asso ne débloque que l'Asso.
- **Trésorier** : son zk / dzk ne touche que le compte de son entité. Un admin choisit le compte sur la fiche du PG. Le PG peut bloquer lui-même l'un ou l'autre dans « Mon compte ».
- **Servir** : un serveur ZK ne sert pas dans les bars de ce côté-là (avant : nulle part).
- **Rôles et personne de confiance** : règle inchangée, un PG ZK sur l'un des deux comptes ne peut toujours pas être ajouté en groupe à un rôle, recevoir la main ni être désigné.
- **Reprise** : un ZK posé à la main avant ce jour reste sur les deux comptes, rien n'est levé. Un blocage automatique reste sur le compte négatif seulement.

## Espace des harpag'ss : suivi de tous les bars (28/12/2026, demande d'Adrien)

- **Un écran « Suivi des bars »** en mode service, pour un rôle lié à une entité : ventes, stocks et encours de tous ses bars, suivi du micromarché, et quatre exports CSV (bar par bar, ventes, stocks, situation du jour). **Lecture seule** : chaque bar garde la main sur son stock.
- **Une série de l'Asso ne voit que l'Asso**, une série du MP que le MP, même en changeant l'adresse.
- **« Encours »** = le montant du stock, au prix d'achat moyen (précision d'Adrien, 28/12). Il s'affiche en premier. L'argent des PG, les negat'ss, les listes de buquage à valider et les ventes hors ligne à régler restent à côté, sous leur propre nom.
- **Mêmes chiffres que les bars** : les ventes suivent la règle des stats d'un bar (`StatsDuBar::buquages`), les stocks celle de l'écran Stock. Les buquages des harpag's pour un service restent dans « Exports compta ».
- **Les articles de l'e-boutique** sont dans les stocks avec leur quantité, sans valeur : le site ne connaît pas leur prix d'achat.
- **Nouvelle permission `SuivreLesBars`**, à donner aux rôles : « Voir les stats » et « Gérer le stock » restent celles d'un seul bar.
- **Une série buque pour tous les services de son entité** : la liste de services autorisés par un admin disparaît (elle remplace le choix du 11/12). La table `services_harpags` n'est plus lue ; elle reste en base pour pouvoir revenir en arrière.

## Cibler les annonces et les amphis, réponses libres aux sondages (28/12/2026)

- **Un seul « Qui est visé ? »** (`app/Domaines/Ciblage`) pour les sondages, les annonces et les plages d'amphi : promos, groupes, rôles, et **responsabilités** (le nom d'un niveau, « chef² », dans n'importe quel rôle).
- **Annonces** : les PG non visés ne la voient ni à l'accueil, ni dans la liste, ni à la connexion. La notification est au choix de celui qui publie (éteinte par défaut), envoyée une seule fois quand l'annonce arrive en ligne (`mytbk:notifier-annonces` pour les annonces planifiées).
- **Amphis** : le public se règle par plage. Les PG non visés ne la voient pas et ne la réservent pas ; le gestionnaire, et ceux qui y ont déjà une réservation, la voient toujours. « Prévenir » une seule fois par plage.
- **Sondages** : formats choix unique, cases à cocher, texte court, paragraphe, nombre, date ; « Autre » à préciser ; réponse facultative (voter vide compte comme un vote et débloque). Un sondage garde une seule question.
- **Réponses écrites et anonymat** : le bulletin n'a aucun lien avec le PG, les textes sortent dans un ordre au hasard, et ceux d'un vote anonyme ne se lisent qu'après la clôture. Le PG est averti que son texte peut le faire reconnaître. Les textes sont effacés à la purge (24 mois) et, pour un vote public, à l'anonymisation du compte.

## Avant le grand déploiement (28/12/2026)

- **Dépanner un compte sans mail** : la fiche d'un PG permet de saisir son adresse et de renvoyer le mail d'accès (`gerer-comptes`). Pour quelqu'un qui a un rôle, seul un admin iresam peut le faire : sinon il suffirait de mettre sa propre adresse sur le compte d'un trésorier pour y entrer. L'ancienne adresse est prévenue.
- **Se rembourser soi-même** : un trésorier n'accepte pas la contestation de son propre buquage, comme pour les autres annulations.
- **Réactiver un compte temporaire expiré** lève son expiration (la tâche de nuit le refermait).
- **Commandes qui effacent ou créent des comptes de démo** : refusées quand `APP_ENV=production` (`Installation\GardeFouDeProd`).
- **Exports compta** : les ventes se lisent par type de mouvement et non par canal, pour compter les annulations du trésorier et l'e-boutique.
- **Easter eggs** : de l'ancien Buqueur, seul le « 71 » de la recherche de PG en caisse est repris (rien avec les animations réduites).

## Réponses d'Adrien au bilan d'avant ouverture (28/12/2026)

- **« Mes buquages » montre tout** : buquages, recharges, envois et annulations des deux comptes, sans limite de date. « Contester » n'apparaît que sur ce qui se conteste encore.
- **Carte refusée chez HelloAsso** : HelloAsso renvoie vers `recharger/retour/{uuid}/echec`, qui dit que le paiement n'a pas abouti (aussi après un retour en arrière). Cette adresse ne change qu'un message : le paiement est relu chez HelloAsso, et crédité s'il est passé.
- **« Pas de compte ? »** : limite par serveur à part (`rechargement.qr_sans_compte_par_heure`, 100 par défaut). La limite de 10 reste pour un PG.
- **Clôturer le service burger** : ferme la prise de commande et range les tickets restants dans « Retirée », sans remboursement. Une commande remboursée après coup par le trésorier sort des ventes du bilan.
- **Contestation acceptée au micromarché** : l'article revient en stock, comme pour une annulation par le trésorier.
- **Accueil** : 2 notifications, puis « Voir plus » avec le nombre restant.
- **Carte prêtée** : un emprunteur sans rôle ne voit que ses dépenses ; les harpag's de l'asso voient tout.
- **Anciennes prom's archivées** par `mytbk:archiver-promos`, sauf celles qu'on nomme (224, 225 et 226 de Cluny). Un PG qui a une responsabilité et un compte sans prom's ne sont jamais archivés.
- **File « prioritaire »** pour les mails qu'on attend devant son écran (mot de passe oublié, nouvelle adresse).
- **Compte temporaire** : la date « expire le » est le dernier jour d'utilisation. Le compte se ferme le lendemain vers 4 h, après la soirée, et non plus le matin même.
- **Inchangés, décision d'Adrien (31/12)** : chiffres du vote anonyme en direct, texte de l'estimation d'alcoolémie.

## « Mon Wi-Fi » repris de l'ancien site (31/12/2026)

Demandé par Adrien, pour le site de test d'abord : module éteint par défaut.
On reprend seulement ce qui sert au PG (état de l'accès, appareils, totaux du
réseau), sans tickets, pannes ni historique des connexions. La passerelle RADIUS
de l'ancien site est réutilisée telle quelle. Le mot de passe Wi-Fi n'est pas
gardé, et l'adresse des appareils n'est gardée que sous forme d'empreinte.

## « Gérer les rôles des autres » ouvre l'écran Rôles (31/12/2026, demande d'Adrien)

La permission existait mais n'était lue nulle part : l'écran restait réservé
aux admins iresam. Qui la porte peut maintenant créer des rôles et gérer les
niveaux, membres et réglages des autres rôles, avec ces limites (règles dans
`GestionRoles`) :

- jamais le rôle des admins iresam ;
- jamais une permission non délégable (`Permission::delegable`) : ni la
  donner, ni toucher un niveau qui la porte ou ses membres ;
- jamais pour soi : on ne s'ajoute pas à un rôle, et sur ses propres rôles la
  permission ne change rien (on garde les droits de son niveau) ;
- « Bars et caisses » reste aux admins iresam.

## « Gérer les bars et caisses » (31/12/2026, demande d'Adrien)

L'écran « Bars et caisses » était réservé aux admins iresam. Une permission
dédiée, non délégable, l'ouvre en entier : bars, postes de caisse, PC
enregistrés, e-boutique, Repro, commandes par tickets. Elle ne donne aucun droit
et ne touche à aucun argent. À savoir : enregistrer un PC comme caisse donne à
ce PC la copie hors ligne des comptes (noms et soldes) du bar.

## Aucun cookie dans une réponse qu'un proxy peut garder (31/12/2026)

Le jour de l'ouverture, le proxy a gardé des images de la biaude avec le cookie
de session de la personne qui les avait demandées, et les a resservies à une
autre, qui s'est retrouvée sur son compte. `Cache-Control: private` ne l'en a
pas empêché. Le site ne compte donc plus sur le proxy : un fichier que le
navigateur peut garder part sans cookie, tout le reste est en `no-store`
(`CacheSansCookie`). Le cache du proxy doit en plus rester coupé : le contenu
réservé (images, justificatifs) n'a pas à y être.

## La prod se met à jour seule depuis main (1/01/2027)

`mytbk-maj-auto` déploie `main` dès que sa CI est verte, après une sauvegarde :
plus besoin d'accéder au serveur à chaque livraison. Fusionner dans `main`, c'est
donc livrer. La mise à jour n'a lieu qu'entre 5 h et 11 h, pour ne pas couper les
caisses en soirée. Un commit n'est essayé qu'une fois. En cas d'échec, retour seul à la
version d'avant, sauf s'il y a des migrations : l'ancien code sur une base déjà
changée serait pire qu'une page de maintenance. Le script tourne en root (à cause
de la sauvegarde) et ne se met pas à jour seul : une fusion ne peut pas changer
ce qui tourne en root.

## La fam's 156 en police Kremlin (2/01/2027)

Partout où le site nomme un PG de fam's 156 (ou de fam's double qui la contient,
comme 92-156), le numéro s'écrit avec la police Kremlin. Le numéro et la règle
sont dans `Fams156`, pas dans un réglage : c'est un clin d'œil, pas une règle
métier. Dans une phrase, 156 n'est reconnu que suivi d'un tabagn's et d'une
prom's, pour ne pas toucher aux montants. Les textes simples ne changent pas :
exports, mails, Vcards, listes déroulantes, boîtes de confirmation du navigateur.
Police de Vic Fieger (2005), « freeware » libre d'usage selon son auteur : fichier
d'origine, non modifié, dans `resources/polices/` (7 Ko, téléchargé seulement si
un 156 est affiché).
