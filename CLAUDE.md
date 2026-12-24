# CLAUDE.md

Les règles sont dans AGENTS.md (communes à tous les outils d'IA) :

@AGENTS.md

# Carte du code (à lire AVANT de chercher dans le dépôt)

**But de cette carte : ne pas relire tout le code à chaque tâche.** Va
directement au bon fichier ; ne lis que ce qui est nécessaire. Si tu
modifies la structure (nouveau domaine, nouvelle route, fichier déplacé,
nouvelle permission), **mets cette carte à jour dans la même PR**.

MyTBK = site interne d'une asso d'élèves : comptes des **PG**, caisses des
bars (buquer = débiter), consos/stock, côté harpag's (HP), RGPD. Laravel 12,
PHP 8.4, MariaDB, Livewire + Flux + Tailwind, Alpine (`resources/js/caisse.js`,
`scan.js` : BarcodeDetector + repli ZXing pour iPhone). Site de dev : https://dev-mytbkv2.iresam.net (fausses données).
Vocabulaire : `docs/glossaire.md`. Pourquoi ces choix : `docs/decisions.md`.

## Règle d'organisation

Logique : `app/Domaines/<D>/` · écran : `app/Livewire/<D>/<Ecran>.php` +
vue `resources/views/ecrans/<d-en-minuscules>/` · test :
`tests/Feature/<D>/` · route : `routes/web.php` (droit vérifié dans la
route ET dans le composant). Les entités Eloquent vivent dans leur domaine
(pas de `app/Models`). Un écran n'a pas de logique : il appelle le domaine.

## Domaines (fichiers clés)

| Domaine | Rôle | Fichiers clés |
|---|---|---|
| `Argent` | **Seul** endroit où l'argent bouge | `Journal` (`enregistrer`, `annuler`, `solde`, `changerModeAbsence`), `NouvelleEcriture`, `Mouvement`, `Solde`, `TypeMouvement`, `Canal`, `Entite` (Asso/Mp), `BuquageLigne`, `TotalConsomme`, `Rechargements` (rechargement « à l'ancienne » : `crediter`, `annuler`, `derniers`, permission `RechargerALAncienne` ; écran `Livewire\Rechargement\RechargerUnCompte`), `MoyenDeRechargement` (liquide/chèque/virement/CB harpag's, référence obligatoire pour chèque et virement), `EnvoisEntrePg` (envoi à un autre PG, même compte, jamais en négatif, mot de passe, annulation par le trésorier ; l'argent passe par `Journal::envoyer` / `annulerEnvoi`, une ligne `EnvoiEntrePg` dans la table `envois` de chaque entité ; module `envois`), `BuquagesLibres` (buquage libre des trésoriers : `buquer` débit ou crédit, `annuler`, motif obligatoire, permission non délégable `BuquageLibre`, plafond `argent.buquage_libre_max_centimes` ; écran `Livewire\Argent\BuquageLibre`) |
| `Annuaire` | PG, groupes, comptes, import, annuaire des rôles | `Pg` (modèle de connexion), `RecherchePg` (**la** recherche d'un PG pour toutes les barres, via `Pg::recherche()` : une fam's exacte sort seule ; `assezLongue` = seuil de saisie ; toute nouvelle barre de recherche de PG l'utilise), `Repertoire` (rôles↔membres, tri grade/prom's, `groupes` = membres d'un rôle déplié rangés par grade ou prom's), `Telephone` (n° facultatif, masquable ; `visible()` = règle unique), `ChangementEmail` (changer son mail depuis Mon compte : mot de passe + lien signé envoyé à la nouvelle adresse + alertes à l'ancienne ; route `settings/email/confirmer/{jeton}`, `ConfirmationEmailController`), `GestionComptes`, `SessionsDuPg` (fermer les connexions ouvertes ailleurs quand le mot de passe change), `ImportComptes`/`ImportDeComptes`, `Groupe`, `EtatCompte`, `SansAlcool`, `BlocageNegatss` (négatif limité à une soirée : ZK automatique à l'heure `argent.heure_blocage_negatss`, levé dès que plus négatif, tout de suite après un rechargement via `leverPour` ; commandes `mytbk:bloquer-negatss` / `mytbk:lever-blocages-negatss`) |
| `Droits` | Rôles, niveaux, permissions | `Permission` (enum, **ajouter une permission = ici**, avec sa `section()` pour l'écran du rôle + `docs/guides/ajouter-une-permission.md`), `GestionRoles` (autoriser une permission, ou la donner à un niveau en tant qu'admin, la donne aux chef² si gestion déléguée et délégable), `Role`, `Niveau`, `ModeService`, `AppartenancesEnMemoire` (les droits d’un PG sont lus une fois par requête ; on écrit dans `roles` / `niveaux` / `membres_role` **seulement par le modèle**, sinon la mémoire n’est pas vidée) |
| `Pians` | Bars et services | `Pians` |
| `Commandes` | Service burger : tickets, cuisine, remboursement | `Commandes` (`prendre`, `avancer`, `reculer`, `annuler`, ruptures, `recap`), `Commande`, `CommandeLigne`, `OptionCommande`, `ServiceCommandes` (= pian's qui prend des commandes), `StatutCommande` ; paye par `Journal` (buquage), carte = `Produit` du pian's, droits `PrendreCommande` + `Cuisine` |
| `Caisse` | Postes, PIN serveur, consos, buquage | `Buqueur` (`buquer`, `annuler`), `RechercheClient`, `Suggestions`, `PinServeur`, `EnrolementCaisse`, `GestionConsos` (`deplacer` = voisin du même groupe ; écran `service/consos` rangé par groupe, repliable ; `changerImage` = image de la tuile), `ImagesConso` (image d'une tuile, logo de bière : fichier hors du public, colonne `produits.image`, servie par `ConsoImageController` route `consos.image`, affichée par `<x-image-tuile>` ; réglages `consos.image_*`), `Produit` (`adresseImage`), `GroupeProduits`, `GroupePrix` |
| `Repro` | Photocopies du zapointe (format × couleur × recto/verso, quantité, options) | `Repro` (`lignes`, `grille`, `fixerPrix`, `pourLaCaisse` : chaque ligne de la grille = un `Produit` du bar, donc l'argent passe par `Buqueur`), `TarifRepro` ; écran `Livewire\Repro\GrilleDePrix` (`service/repro`, `GererProduits`) ; panneau de caisse `ecrans/caisse/_repro.blade.php` + `repro*` dans `caisse.js` ; guide `docs/guides/gerer-le-repro.md` |
| `Boutique` | E-boutique du C-vis : catalogue, commandes payées par buquage, livraison (date estimée + lieu) | `Boutique` (`commander`, `annuler`, `planifier`, `livrer`, `enregistrerArticle`, `fixerLeStock`, `changerImage`), `BoutiqueArticle` (invisible à 0 de stock : `enVente`), `BoutiqueCommande`, `BoutiqueLigne`, `StatutBoutique`, `ImagesBoutique` (images via `NettoyageImage`, servies par `BoutiqueImageController`, route `boutique.image`) ; `pians.boutique` (bouton dans `admin/pians`), module `boutique`, permissions `AcheterALaBoutique` (PG, donnée par un rôle) et `GererBoutique` (rôle du pian's) ; écrans `Livewire\Boutique\{Acheter,Commandes,Catalogue}` ; guide `gerer-l-eboutique.md` |
| `Biaude` | « Ma Biaude » (moutarde, zados, col, rallonge, fanals, bande, zones grises, manches et manche dépliée, poches, galons, patchs et pins) : dessin et 3D dans le navigateur ; apparences enregistrées sur le compte du PG (réglages `biaude.*`, RGPD : export + anonymisation) | `FichiersBiaude` (modèle 3D, exemples et polices **hors du dépôt**, dans `storage/app/private/biaude`), `BiaudeFichierController` (route `qveur.biaude.fichier`), `Apparences` (`enregistrer` : images par `NettoyageImage`, `supprimer`, `oublier`, `pourMesDonnees`), `OptionsBiaude` (options acceptées d'une apparence : **une option de plus = `regles` + `ranger`**), `Bandes` (les 32 bandes et leurs couleurs), `Blasons` (auteur et licence de chaque dessin de `resources/blasons`), `Zones` (zones de « Remplir le gris »), `Galons` (places, styles et drapeaux des petites bandes), `ApparenceBiaude`, `ImageBiaude`, `ApparenceBiaudeController` (JSON `qveur/biaude/apparences`, propriétaire seul) ; écran `Livewire\Biaude\Configurateur` (`qveur/biaude`, `VoirQveur`) ; dépôt des fichiers par l'admin : `Livewire\Biaude\Fichiers` (`admin/biaude`, `reglages-avances`, `FichiersBiaude::deposer/retirer`, contrôle du contenu, réglage `biaude.fichier_max_mo`) ; `resources/js/biaude.js` (page) et `resources/js/biaude/` (`tissus`, `habits`, `blasons`, `patron` (manche dépliée), `roue`, `rubans`, `drapeaux` dessin, `matieres` grain du tissu, `geometrie`, `coutures`, `zones`, `galons`, `patchs` pièces cousues, `page-manches`, `page-zones`, `page-galons` et `page-patchs` bulles, `scene` 3D et gestes (dessine à la demande : tout changement appelle `redessiner`), `serveur` (appels JSON), `sauvegardes` anciennes apparences IndexedDB à reprendre, `polices`), `resources/css/biaude.css` (suit les jetons du site, ne les redéfinit pas : un test le vérifie) ; guide `installer-la-biaude-3d.md` |
| `Stock` | Articles, réceptions, inventaires | `Stock`, `ArticleStock`, `Conditionnement`, `BonReception`, `Inventaire`, `MouvementStock`, `Saisie` |
| `Harpags` | Côté HP | `ListesDeBuquage`, `BuquagesDeService`, `Negatss`, `ExportsCompta`, `EcritureCsv`, `LotBuquage` |
| `Justificatifs` | Pièces jointes de stock | `Justificatifs`, `Justificatif` |
| `CarteBleue` | CB de l'asso, relevés, budgets | `CarteBleue`, `DepenseCb`, `ReleveBancaire`, `BudgetCb`, `PretCarte` |
| `Contestations` | Contestation d'un buquage | `Contestations`, `Contestation` |
| `Alcoolemie` | Taux estimé, sans alcool | `Alcoolemie`, `ModeleAlcoolemie`, `ProfilCorporel` |
| `Amphis` | Réservation d'amphi : plages, créneaux, PDF, projection | `Amphis` (règles, réserver/déplacer/annuler), `DepotsPdf` (fichiers, zip, purge), `DroitsAmphis` (qui gère quoi), `Horloge` (heure de l'école ↔ UTC ; **tout affichage d'un instant passe par `Horloge::afficher($instant, 'd/m H:i')`**, jamais `->format('… H:i')` direct : un test le vérifie ; les heures de règle — fin de soirée, blocage negat'ss, nouveau jour des commandes — se lisent avec `Horloge::local(now())` ; un jour entier à comparer à la base = `Horloge::debutDuJour/finDuJour`, « aujourd'hui » = `Horloge::aujourdhui()`), `Amphi`, `PlageAmphi`, `ReservationAmphi`, `StatutReservation` |
| `Images` | Contrôle et nettoyage de **toute** image envoyée | `NettoyageImage` (type lu dans le contenu, JPEG/PNG/WebP, ré-encodage WebP, réduction ; **toute nouvelle image envoyée au site passe par lui**), `ImageRefusee` ; utilisé par `Annonces\ImagesAnnonce` et `Caisse\ImagesConso` |
| `Annonces` | Annonces : texte + images en carrousel, normales (accueil) ou importantes (à la connexion, « J'ai lu » une fois par PG) | `Annonces` (cycle brouillon → publiée → retirée, `enLigne`, `aLire`, `marquerLue`, `enregistrer`, RGPD), `ImagesAnnonce` (**seul** endroit qui garde une image d'annonce : nettoyage par `Images\NettoyageImage`, hors du public), `Annonce`, `AnnonceImage`, `StatutAnnonce` ; permission `PublierAnnonce` (gate `gerer-annonces`) ; réglages `annonces.*` ; guide `docs/guides/publier-des-annonces.md` |
| `Accueil` | Accueil personnalisé du PG : raccourcis (ordre choisi) et blocs cachables | `PersonnalisationAccueil` (`catalogue` : **nouveau raccourci = une ligne ici + sa règle dans `disponible`**, `BLOCS`, `aAfficher`, `blocVisible`, `enregistrer`) ; colonnes `pg.accueil_raccourcis` / `accueil_blocs_caches` ; écran `Livewire\Accueil\MonAccueil` (`settings/accueil`, onglet « Mon accueil » de Mon compte). Les alertes ne se cachent jamais. |
| `Navigation` | Bouton « Retour » = page parente | `PageParente` (table « nom de route → [parente, libellé] » ; **nouvelle page = une ligne ici**, un test l'impose ; `roles.gestion` selon la personne) ; composant `<x-bouton-retour />` sans argument (pas d'historique du navigateur) |
| `Exances` | Calendrier des exances | `CalendrierExances` |
| `Sondages` | Sondages : proposer, valider, voter (public ou anonyme), vote obligatoire qui bloque la conso | `Sondages` (tout le cycle ; `bloquantPour(Pg)` : appelé par `Buqueur::verifierClient` (caisse, commandes burger) et `Micromarche::acheter` ; tout nouveau point de consommation doit l'appeler aussi ; rappel d'accueil = `Livewire\Sondages\Rappel`), `Sondage`, `ExportSondage`, `ParticipationSondage` / `BulletinSondage` (sans lien si anonyme), `DispenseSondage` |
| `Rgpd` | Charte, export, effacement, purge | `DonneesPersonnelles` (export + anonymisation), `Charte`, `PurgeDonnees`, `DemandeEffacement` |
| `Reglages` | Réglages modifiables en admin | `Reglages::valeur('…')` (table lue une fois par requête : `ReglagesEnMemoire`, écrire seulement par `Reglages::definir`) ; secret d'API = `'secret' => true, 'chiffre' => true` (stocké chiffré, jamais réaffiché : `estEnEcritureSeule`) ; défauts dans `config/mytbk.php` ; écran en 7 familles (`Reglages::FAMILLES`) qui contiennent les thèmes (`Reglages::GROUPES`) : **un nouveau préfixe de clé = une ligne dans GROUPES ET dans FAMILLES** (un test le vérifie) ; montants saisis en euros (`Reglages::saisie`, `explication`) ; `Modules::actif('amphis')` = module allumé/éteint (réglages `modules.*`, middleware `module:<nom>` sur les routes, menu/outils/accueil masqués ; un nouveau module = une constante dans `Modules` + son réglage + le middleware) |
| `Rechargement` | Rechargement en ligne par HelloAsso (compte Asso seulement) | `RechargementsEnLigne` (`demarrer`, `verifier` = seul chemin vers un crédit, après relecture chez HelloAsso ; `depuisNotification`, `rattraper`), `HelloAsso` (seul client de l'API : jeton OAuth, checkout intents), `RechargementEnLigne`, `StatutRechargementEnLigne`, `CodeQr` (SVG, bacon/bacon-qr-code), `demarrerPassage` (conso payée par QR par quelqu'un sans compte : crédite le `ClientDePassage`, compte technique archivé, puis `Buqueur` buque le panier ; écran `Livewire\Rechargement\PayerSansCompte`), `qrEnCaisseOuvert`, `AlerteNegatif` (PG en négatif : alerte d'accueil `Livewire\Rechargement\AlerteNegatif` + mail `NegatifNotification`, réglages `argent.rappel_negatss_actif` / `argent.heure_rappel_negatss`) ; réglages `helloasso.*` (où va l'argent, secrets chiffrés) ; guide `docs/guides/brancher-helloasso.md` |
| `Stats` | Stats d'un bar (écran `service/stats`) | `StatsDuBar` (`pour`, `parHeure` = grille heure × conso avec pic, heures à l'heure de l'école via `Horloge`, `csv`) ; écran `Livewire\Stats\EcranStats` |
| `Usage` | Mesure d'usage **anonyme** (pages, clics, choix de Mon accueil ; jamais de PG) | `Usage` (`compter`, `classement`, `parSemaine`, `purger`), middleware `CompterLesPages` (pages vues), `UsageClicController` (`POST usage/clic`), `resources/js/usage.js` (clics sur le menu et sur tout `data-stat="cle"` : **un nouveau bouton à mesurer = un `data-stat`**), écran `Livewire\Usage\EcranUsage` (`admin/usage`, `reglages-avances`) ; réglages `usage.*` ; table `usage_compteurs` |
| `Notifications` | Notifications dans le site, mail en option, push par appareil | `Pg::canauxDeNotification()` (`database` + `mail` si le PG l'a demandé dans Mon compte + push s'il a un appareil abonné) ; un avis simple = `new Avis(TypeNotification::…, titre, texte, lien)` (envoyé après la transaction) ; une autre notification fait `via` = `canauxDeNotification(TypeNotification::…)`, un `toArray` (titre, texte, lien) et `use EnvoiParPush;` (tests) ; `TypeNotification` = familles que chaque PG coupe ou non dans Mon compte (`pg.notifications_coupees`, `veutLesNotifications`) ; messages : recharge (`Rechargements`, `RechargementsEnLigne`), ZK/déblocage (`BlocageNegatss`), envoi reçu (`EnvoisEntrePg`), commande prête (`Commandes`), sondage publié + rappel 24 h + conso bloquée (`Sondages::envoyerLesRappels`, commande `mytbk:rappeler-sondages`) ; `NotificationsPush` (clés VAPID du `.env`, `abonner`, `desabonner`, `message` ; paquet webpush, table `push_subscriptions`, guide `envoyer-des-notifications-push.md`) ; bandeau `Livewire\Notifications\Bandeau` sur l'accueil ; les mails de sécurité restent `['mail']` |
| `Aide` | Tutos en PDF, un par parcours (bulle « i » des pages, page Aide) | `Tutos` (catalogue `resources/tutos/catalogue.json` + PDF, `FAMILLES`, `trouver`, `chemin` ; **chacun ne voit que les tutos de ses rôles** : `visiblePar`, `pour`, clé `droits` du parcours = permissions ou `chef`, vide = tout PG, admin iresam = tout ; même règle pour la page, la bulle « i » et le téléchargement), `TutoController` (route `aide.tuto`), écran `Livewire\Aide\ListeDesTutos` (`aide`, entrée « Tutos » du menu, tout PG, liste filtrée par ses rôles) ; `<x-info tuto="cle">` ; les PDF ne s'écrivent pas à la main : parcours `docs/tutos/parcours/<cle>.mjs`, script `docs/tutos/generer.mjs`, mise en page `gabarit.mjs`, aides `preparer.mjs`, `TutosSeeder` ; guide `docs/guides/refaire-les-tutos.md` |
| `Historique` | Journal « qui a fait quoi » | `Historique::noter(...)` ; `LectureHistorique` (l'historique en phrases pour `<x-historique>` : une action qui s'affiche sur un écran = une ligne dans `PHRASES`, jamais de code ni de JSON à l'écran) |
| `Micromarche` | Libre-service sur téléphone (pian's `libre_service`) | `Micromarche` (`parCode`, `acheter`, `annuler`, plafonds, `ventes`), `EcartsInventaire`, `CodeBarres128` (SVG), `AchatRefuse` ; l'argent passe par `Journal` (canal `micromarche`), le stock par `Stock` |
| `Migration` | Reprise de l'ancien Buqueur (une fois) | `MigrationBuqueur` (PG, pian's, soldes ; options `--annuaire` / `--foys` / `--volume-fut-cl`), `MigrationAnnuaire` (boquettes → rôles sans droit, boul'ss → niveaux), `MigrationFuts` (fûts du foy's → articles de stock ; connexion `buqueur_foys`), `RapportMigration` ; `PreparationDuTest` (commande `mytbk:preparer-test`, site de test seulement : comptes de démo `@example.test` + rôles des bars repris, guide `charger-les-vraies-donnees-sur-le-test.md`) ; guide `docs/guides/migrer-l-ancien-buqueur.md` |

## Écrans et routes (`routes/web.php`)

- **Provenance d'un mouvement** (Asso / MP) : composant `x-pastille-compte` (jetons `--mytbk-asso`, `--mytbk-mp`), utilisé à l'accueil et dans « Mes buquages ».
- **PG** : `accueil` (`Mytbk\Accueil`, avec le bloc `Commandes\MesCommandes` qui suit les tickets), `mes-commandes` (`Commandes\HistoriqueDesCommandes`), `mon-pin`, `annuaire` (`Annuaire\Annuaire`, tout PG connecté ; affiché « Annuaire & Vcard », avec le bouton des Vcards en tête), `tuysse`/`qveur` (`Liens\*`, permissions `VoirTuysse`/`VoirQveur`, textes et mots de passe = réglages ; `qveur` s'affiche « Ressources » ; polices et Vcards par `QveurController`, Vcards = `Annuaire\CarteContact`, ouvertes à tout PG connecté), `qveur/biaude` (`Biaude\Configurateur`, lien dans Ressources), `qveur/signature` (`Signature\Generateur`, `VoirQveur`, lien dans Ressources : signature gadz en SVG/PNG/PDF, tout dans le navigateur, `resources/js/signature.js` + `signature/pdf.js` sans bibliothèque, polices Clun'sois/Zagoth de `qveur.police`), `settings/*` (compte,
  données RGPD, mot de passe), `contestations` (`Contestations\Mes`).
- **Rechargement en ligne** (PG) : `recharger` (`Rechargement\RechargerEnLigne`, entrée du menu PG si ouvert) ; sans connexion : `recharger/retour/{uuid}` (`RetourHelloAssoController`, relit le paiement, ne montre ni nom ni solde) et `POST helloasso/notification` (`NotificationHelloAssoController`, sans CSRF : `bootstrap/app.php`).
- **Envoyer à un PG** : `envoyer` (`Argent\EnvoyerAUnPg`, en deux temps : préparer puis confirmer avec le mot de passe ; bouton sur l'accueil, entrée du menu PG) ; trésorier : `service/envois` (`Argent\EnvoisDuCompte`, permission `Tresorerie`, « à vérifier » en tête, annulation avec motif). Libellés « Envoi à … / Reçu de … » de l'accueil : `EnvoisEntrePg::libelles`.
- **E-boutique du C-vis** : `boutique` (`Boutique\Acheter`, gate `acheter-boutique`, module `boutique`, entrée « C-vis » du menu PG sous Micromarché) ; gestion en mode service : `service/boutique` (`Boutique\Commandes`) et `service/boutique/catalogue` (`Boutique\Catalogue`), permission `GererBoutique`. « Envoyer à un PG » n'est plus au menu : bouton sur `recharger`.
- **Micromarché** (PG, téléphone) : `micromarche` (`Micromarche\Acheter`, tout PG connecté ; panier côté serveur et verrouillé, scan par `x-champ-scan`, ticket avec « Annuler » quelques secondes). Entrée « Micromarché » du menu PG si un pian's `libre_service` existe.
  Gestionnaire (rôle du pian's en mode service) : `service/micromarche` (`Micromarche\Suivi`, permission `GererStock` : ventes, écarts d'inventaire et alerte, `EcartsInventaire`) et `service/micromarche/codes` (`CodesImprimes`, permission `GererProduits` : codes `MMK-n` des articles sans code-barres, `CodeBarres128`). Réception, inventaire et stock sont ceux du domaine `Stock`.
- **Amphis** : `amphis` (`Amphis\Calendrier`, tout PG), `amphis/mes-reservations` (`Amphis\MesReservations`), `amphis/reservations/{r}/pdf` (`PdfAmphiController`, auteur ou gestionnaire) ; gestion en mode service, permission `GererAmphis` : `service/amphis` (`Gestion`), `service/amphis/plages/{plage}` (`GestionPlage`), `…/projection` (`Projection`, layout `layouts/projection`), `…/pdf.zip` (`ZipAmphiController`). Heures : toujours via `Horloge`. Guide `docs/guides/gerer-les-amphis.md`.
- **Annonces** : `annonces` (`Annonces\Liste`, tout PG ; le bloc de l'accueil est `Annonces\Bloc`), `annonces/a-lire` (`Annonces\ALire`, layout `page`, hors du middleware `annonces.lues` ; le middleware `AnnoncesLues` y renvoie tout GET tant qu'une annonce importante n'est pas lue, sauf caisse, service burger et `annonces.image`), `annonces/gestion`, `annonces/nouvelle`, `annonces/{annonce}/modifier` (`Gestion`, `Editer`, permission `PublierAnnonce`), `annonces/images/{image}` (`AnnonceImageController`). Composants `<x-annonce>` (aperçu compris) et `<x-carrousel>` (`resources/js/annonces.js`, section « Annonces » d'`app.css`). Démo : `AnnoncesSeeder` (`annonces@example.test` / `password`).
- **Mode service** (`/service/...`, `Livewire\Service\Tableau`) :
  `service/caisse` (caisse en mode service), `service/consos`
  (`Caisse\GestionConsos`), `service/repro` (`Repro\GrilleDePrix`, prix du Repro), `service/stock[/reception|/inventaire]`
  (`Stock\*`), `service/harpags/{negatss,buquer,listes,justificatifs,exports}`
  (`Harpags\*`, `Justificatifs\Verification`), `service/listes/nouvelle`,
  `service/carte-bleue[/releve|/budgets]` (`CarteBleue\*`),
  `service/stats` (entrée « Stats » du menu latéral, permission `VoirStats`), `service/contestations`, `service/buquages-du-service`.
  Conso payée par QR sans compte : `service/caisse/payer-qr` (`Rechargement\PayerSansCompte`, mêmes droits et réglage ; lien « Pas de compte ? » sur la page du QR code).
  QR code HelloAsso en caisse : `service/caisse/recharger-qr` (`Rechargement\QrEnCaisse`, rôle de bar avec `Buquer`, bars Asso, réglage `rechargement.qr_caisse_actif` ; bouton « Recharger » dans `ecrans/caisse/buquage.blade.php`, mode service seulement).
  Buquage libre des trésoriers : `service/buquage-libre` (`Argent\BuquageLibre`, permission `BuquageLibre`, exports compta source « Buquages libres »).
  Rechargement à l'ancienne : `service/recharger` (`Rechargement\RechargerUnCompte`, rôle avec `RechargerALAncienne` ou `ApproLiquideMp`, guide `docs/guides/recharger-un-compte.md`).
  Service burger : `service/commandes` (`Commandes\PriseDeCommande`, permission `PrendreCommande`), `service/commandes/cuisine` (`Commandes\Cuisine`, permission `Cuisine` : colonnes, chrono, récap, ruptures, annulation avec PIN, adresse de l'écran public), `service/commandes/bilan` (`Commandes\Bilan`, `Cuisine` : bilan d'une journée, `Commandes::bilan`), `service/commandes/options` (`Commandes\OptionsDeLaCarte`, `GererProduits`, logique `OptionsDeCarte`) ; les burgers eux-mêmes se gèrent dans `service/consos`. Démo : `CommandesSeeder` (`burgers@example.test` / `password`).
- **Écran public des numéros prêts** (sans connexion, adresse secrète créée par la cuisine) : `commandes/ecran/{jeton}` (`Commandes\EcranPublic`, layout `caisse`, que des numéros de ticket). Activer le module sur un pian's : `admin/pians` (`Pians\ListePians`, bouton « Prend des commandes »).
- **PC du bar** : `caisse` (`Caisse\Ecran`, middleware `poste.caisse`),
  `caisse/enregistrer` (`Caisse\EnregistrerPc`). `Caisse\Ecran` et
  `Service\Caisse` héritent de `Caisse\EcranDeBuquage`.
- **Sondages** (`Livewire\Sondages\*`) : `sondages` (liste d'un PG, entrée du menu), `sondages/{sondage}` (voter, résultats), `sondages/gestion`, `sondages/nouveau`, `sondages/{sondage}/modifier`, `sondages/{sondage}/gerer` (valider, refuser, clôturer, annuler, dispenser), `sondages/{sondage}/export.csv`. Permissions `CreerSondage` / `PublierSondage` (gate `gerer-sondages`). Dates saisies à l'heure `Sondage::FUSEAU`.
- **Admin** : `admin/pg`, `admin/groupes`, `admin/import-comptes`,
  `admin/demandes-effacement` (droit `gerer-comptes`) ; `admin/roles`,
  `admin/pians` (`admin-iresam`) ; `admin/reglages` (`reglages-avances`) ;
  `sans-alcool` ; `roles/{role}` (`Droits\GestionRole` ; permissions par section = `<x-permissions-par-section>`).
- **Modèles CSV téléchargeables** : contrôleurs `Modele*Controller` dans
  `app/Http/Controllers` (règle n° 14 d'AGENTS.md).
- **Menu latéral** : `components/layouts/app/sidebar.blade.php` (une seule liste de groupes construite en tête de fichier ; nouvelle entrée = une ligne `$ligne(...)` avec sa permission). Sélecteur de mode en haut (`mode.pg` / `mode.service`), mode PG = Accueil, Mes buquages, Micromarché / Vie de l'école / Prévention / Administration (repliée sauf sur ses pages) ; mode service = Outils du rôle / Au bar / Suivi / Harpag's. « Mon PIN serveur », Réglages et déconnexion : `partials/menu-profil.blade.php` (PC et téléphone). Styles : section « Menu » d'`app.css`. Tests : `tests/Feature/Navigation/`.
- Middlewares : `charte` (`CharteAcceptee`), `poste.caisse`, `CompteUtilisable` ; `EntetesDeSecurite` (toutes les réponses : pas d'affichage dans le cadre d'un autre site, `nosniff`, caméra réservée au site, HSTS en HTTPS ; une réponse qui pose déjà son en-tête garde le sien).
- Commandes artisan (`app/Console/Commands`, planifiées dans
  `routes/console.php`) : `mytbk:verifier-soldes`, `mytbk:migrer-buqueur`,
  `PurgerDonnees`, `DesactiverComptesExpires`, `LeverSansAlcoolTermines`,
  `BloquerNegatss`, `LeverBlocagesNegatss`, `VerifierPaiementsHelloAsso` (toutes les 5 min), `PrevenirNegatss` (rappel mail, toutes les heures), `RappelerSondages` (toutes les 15 min),
  `CreerAdminIresam`.
- Tout nouveau groupe de routes derrière `charte` ajoute aussi `annonces.lues` (sinon les annonces importantes n'y interrompent pas).

## Où ajouter quoi

| Je veux… | Je touche… |
|---|---|
| Une permission | `Permission` + `GestionRoles` si délégable + test (guide `ajouter-une-permission.md`) |
| Un réglage | `config/mytbk.php` (section `reglages`) + lecture `Reglages::valeur` + test |
| Un nouveau type de mouvement | `TypeMouvement`, `Journal` (via `NouvelleEcriture`), test dans `tests/Feature/Argent` + doc glossaire |
| Une page | classe `app/Livewire/<D>/`, vue `resources/views/ecrans/<d>/`, route + droit, une ligne dans `PageParente::TABLE` (bouton Retour), `tests/Feature/<D>` (guide `modifier-une-page.md`) |
| Un import CSV | page + `Modele*Controller` (modèle avec ligne d'exemple) + test « l'aperçu comprend le modèle » (voir `ExportsComptaTest`) |
| Une donnée sur une personne | `DonneesPersonnelles` (export + anonymisation) + registre `docs/rgpd.md` |
| Une page lisible et accessible | guide `docs/guides/ui-et-accessibilite.md` (échelle de texte, contrastes, zones tactiles, focus, textes courts) |
| Une animation, une section repliable | `app.css` (« Mouvement » : classes `.appui`, `.repli`, réglage `html[data-mouvement]`) ; section repliable avec recherche et « Tout replier » = `<x-repli>` + `x-data="repliables"` (`resources/js/repli.js`) ; cases rangées par section avec compteur = `<x-permissions-par-section>` ; mot de passe = `viewable` sur `flux:input` ; guide `ui-et-accessibilite.md` |
| Une liste de personnes lisible, surligner une recherche | annuaire : `ecrans/annuaire/_personne.blade.php` (colonne fam's/prom's, grade, bouton d'appel ; classes `.annuaire-*` d'`app.css` ; rôle déplié = `_role.blade.php` : en-tête collé en haut, membres en retrait, groupes titrés) ; `<x-surligne :texte :recherche>` (`RecherchePg::morceaux`) ; démo `AnnuaireSeeder` |
| Une liste déroulante | `<flux:select>` + `<flux:select.option>`, jamais de `<select>` natif (un test l'interdit) : la vue `resources/views/flux/select/variants/default.blade.php` affiche la liste du site (`resources/js/liste.js`, section « Listes déroulantes » d'`app.css`) et garde le vrai `<select>` caché pour `wire:model` ; guide `ui-et-accessibilite.md` |
| Expliquer une fonction sans alourdir l'écran | `<x-info>` (bulle « i » cliquable, `components/info.blade.php`), guide `ui-et-accessibilite.md` |
| Un écran de tuiles d'outils (mode service) | `<x-lien-outil :route icone libelle test :principal>` (une ligne cliquable ; `principal` = dégradé plein) ; liste dans `ecrans/service/tableau.blade.php` |
| Titres, sections, liens d'action | échelle dans `app.css` (« Hiérarchie typographique ») : `flux:heading` (xl = page, sinon section), classes `.bloc` (section de texte avec repère), `.texte-lu` (texte à lire), `.lien-action` (ligne cliquable), jeton `--mytbk-repere` ; dégradés `--mytbk-degrade` (cadres, barres `.barre-degrade`) et `--mytbk-degrade-bouton` (boutons pleins Flux, ciblés dans `app.css` ; pas les `h-6`/`h-8`) |
| Une page qui ne dépasse jamais de l'écran (téléphone, grand texte) | règles communes dans `app.css` (« Rien ne dépasse de l'écran » : boutons qui passent à la ligne, blocs en `min-width: 0` dans la couche base, onglets et rangées `sans-barre`) ; dans un écran : `flex flex-wrap` pour une rangée de boutons, jamais `min-w-56` et plus (écrire `min-w-[min(14rem,100%)]`) ; contrôle dans un vrai navigateur `tests/navigateur/debordements.mjs` (toutes les routes, comptes de démo, 360/320 px, 3 tailles de texte ; tâche « debordements » de la CI) ; test `tests/Feature/Style/RienNeDepasseTest.php` ; guide `ui-et-accessibilite.md` |
| Un tableau lisible sur téléphone, un squelette de chargement | `data-cartes` + `data-label` sur `flux:table` (`app.css`, « Tableau en cartes ») ; `<x-squelette wire:loading.flex wire:target>` (guide `ui-et-accessibilite.md`) |
| Une valeur à copier d'un appui (mot de passe partagé) | `<x-a-copier libelle :valeur test>` ; `resources/js/copier.js`, guide `ui-et-accessibilite.md` |
| Une coche verte après « Enregistrer » | `<x-sauvegarde>` autour du bouton (`x-on:click="demander()"`) + `$this->dispatch('enregistre')` côté serveur quand c'est réussi ; `resources/js/sauvegarde.js`, guide `ui-et-accessibilite.md` |
| Un thème (autre palette, décor) | `resources/css/theme-noel.css` (jetons sous `html[data-theme='noel']`, + `.dark`), option dans `livewire/settings/appearance.blade.php`, une ligne dans `partials/head.blade.php`, test de contraste `tests/Feature/Style/ThemeNoelTest.php`, guide `ui-et-accessibilite.md` (« Thèmes ») ; décor seulement hors mode service (`body[data-service]`), coupé par « Animations réduites » ; dessins SVG du décor de Noël (traîneau, paysage au pied de la page) = `components/decor-noel/`, posés dans `layouts/app.blade.php` (et l'en-tête du téléphone dans `layouts/app/sidebar.blade.php`) |
| Une couleur / un style | jetons `--mytbk-…` dans `resources/css/app.css` (`bg-surface`, `text-marque`…), jamais de couleur en dur (un test l'impose : `tests/Feature/Style`). Focus clavier : jeton `--mytbk-focus` ; petit bouton-icône : classe `zone-tactile` (zone de 44 px) |
| L'appli installable (icône, plein écran) | `public/manifest.json`, icônes `public/icones/`, service worker `public/sw.js` (ne met en cache **que** `hors-ligne.html` ; affiche les notifications poussées), `resources/js/appli.js` (enregistrement, bouton d'installation, abonnement push `notificationsPush`, « tirer pour actualiser » sauf caisse et `data-sans-rafraichir`), encart `<x-installer-appli />` dans Mon compte ; tests `tests/Feature/Appli/` |
| Le déploiement du site de test | `deploiement/` (script + systemd, la VM tire `main` si la CI est verte), guide `docs/guides/deployer-le-test.md` |
| Les mails (config serveur) | guide `docs/guides/envoyer-des-mails.md` (relais OVH, `.env` du serveur, worker de la file) |
| Un tuto en PDF, ou refaire les captures après avoir changé une page | `docs/tutos/parcours/<cle>.mjs` puis `node docs/tutos/generer.mjs <cle>` ; `<x-info tuto="cle" />` dans le titre de la page ; guide `refaire-les-tutos.md` |
| De fausses données | `database/factories`, `database/seeders` (jamais de vraies) |

## Tests

- Tout est dans `tests/Feature/<Domaine>/`, sur MariaDB (bases principale
  + `mp`). `tests/TestCase.php` fournit des aides (ex. `adminIresam()`) :
  lis-le avant d'écrire un test. Fabriques : `Pg::factory()`, `Pians`,
  `Role`, `Produit`, `ArticleStock`, `Groupe`.
- **CI GitHub** (`.github/workflows/tests.yml`) : Pint, build Vite,
  `php artisan test`. Dans les fils sans PHP/MariaDB local : **pousse la
  branche et lis la CI** (`gh run list`, `gh run view --log-failed`) ;
  ne réinstalle pas PHP localement. Formatage : `vendor/bin/pint`.
- **Débordements** : la tâche « debordements » de la CI ouvre toutes les pages dans un navigateur (`tests/navigateur/debordements.mjs`) ; son journal nomme la page, la taille de texte et l'élément qui dépasse.
- Ne relance que ce qui a échoué en corrigeant.

## Interface

Moderne, esprit Apple mais **sobre** (gris neutres, bordures fines, petits
arrondis, pas d'effet verre, pas de look « générique IA »). Accent **violet
I-Resam** et dégradé I-Resam (logo `app-logo-icon`), page en **feuille posée**
sur PC, retours au clic animés et réglage « Animations » (guide
`ui-et-accessibilite.md`, « Mouvement »). Prévoir des
**retours en arrière / annulations**. Utilisable sur téléphone. Les exports
harpag's doivent suffire à la compta.

## Workflow PR

Branche depuis `main`, jamais de push sur `main`. PR avec le gabarit
`.github/pull_request_template.md`. La zone argent, `config/mytbk.php`,
`.github/` et `AGENTS.md`/`CLAUDE.md` sont relus par Adrien (CODEOWNERS) :
**c'est lui qui fusionne**. Vérifie les PR ouvertes (`gh api
repos/iresamcluny/mytbk-v2/pulls`) pour éviter les conflits (fichiers
communs : `routes/web.php`, `Permission`, `config/mytbk.php`, migrations).
