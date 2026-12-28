# Panneau harpag's : negat'ss et buquer pour un service

Pour les harpag's d'une série (HA pour l'Asso, HMP pour le MP). Tout se fait
en **mode service** : Accueil → carte « Mode service » → ton rôle de série.

## Mise en place (admin iresam, une fois par série)

1. Créer le rôle de la série en **choisissant l'entité** (Asso ou MP), voir
   [Créer un rôle](creer-un-role.md).
2. Autoriser les permissions voulues (« Buquer au nom d'un service », « Voir et
   exporter les negat'ss », « Voir et exporter les stocks, les encours et les
   ventes de tous les bars »…), puis les donner au niveau voulu (le chef² le fait).

La série peut buquer pour **tous les bars et services de son entité**, sans autre réglage.

## Suivi des bars

« Suivi des bars » (permission « Voir et exporter les stocks, les encours et les
ventes de tous les bars de l'entité ») : tu regardes, sans rien modifier.

- **Ensemble** : l'encours d'aujourd'hui (le montant du stock, au prix d'achat
  moyen, sans l'e-boutique), l'argent des PG, les negat'ss et ce qui reste à
  régler ; puis une ligne par bar avec ses ventes sur la période, son encours et
  ce qui est à suivre. Touche un bar pour voir ses ventes en détail.
- **Ventes** : conso par conso, bar par bar. Avec un bar choisi, les mêmes stats
  que celles que le bar voit chez lui (fûts et heures compris).
- **Stocks** : chaque article, sa quantité, son prix d'achat moyen et sa valeur.
- **Micromarché** (s'il est sur ton compte) : ses ventes et ses écarts d'inventaire.
- **Exports** : un bouton CSV par tableau. Chaque export est noté dans l'historique.

## Buquer pour un service

- **Un PG** : choisis le service, cherche le PG, saisis le montant et la
  description (« Pull taille M »). Le PG voit « Harpag's (C-vis) : Pull taille M ».
- **Une liste** : télécharge le modèle CSV (`identifiant;montant;description;motif`).
  L'identifiant est « buque fam's » (exemple : `Machin 92-123`), avec la prom's si
  deux PG portent le même nom (`Machin 92-123 Cl225`), ou le numéro
  du compte. Dépose le fichier : l'**aperçu** marque chaque ligne OK, en
  avertissement (le compte passera en négatif) ou en erreur. **S'il reste une
  erreur, rien n'est buqué** : corrige le fichier et recommence.
- **Comptes bloqués ou désactivés** : tu peux les buquer (pour récupérer un
  negat'ss, une cotisation) avec un **motif obligatoire**.
- **Se tromper** : « Annuler » sur un buquage, ou « Annuler le lot » pour tout
  un fichier. Le PG est recrédité par une contre-écriture ; rien n'est effacé.

## Negat'ss

La liste des comptes en négatif de ton entité, avec recherche, filtres par
prom's et tabagn's, tri, et **export CSV** (s'ouvre directement dans Excel).
Lecture seule.

## Exports pour la compta

« Exports compta » (permission « Exporter les mouvements et les bilans
harpag's ») : choisis la période et, si tu veux, un service.

- **Bilan par service** : nombre de buquages, total buqué, annulé, net.
- **Détail des mouvements** : une ligne par buquage ou annulation (date, service,
  PG, montant, description, qui l'a saisi, numéro du lot, mouvement annulé).

Les deux sont des CSV pour Excel, et se recoupent : la somme du détail est
le net du bilan. Les negat'ss ont leur propre export.

**Rechargements** (« Quoi » → Rechargements) : toutes les entrées d'argent du
compte (liquide, chèque, virement, CB au TPE des harpag's, HelloAsso) et leurs
annulations, avec un **bilan par moyen** (reçu, annulé, net). Le motif donne la
référence (n° de chèque, libellé du virement, n° de commande HelloAsso) pour
rapprocher avec le relevé. La CB des harpag's n'apparaît plus dans les
buquages harpag's : c'est un rechargement, pas une vente.

## Listes envoyées par les bars

- **Côté bar** (permission « Soumettre une liste de buquage ») : mode service →
  « Liste de buquage ». Décris la liste, donne le montant par unité, ajoute les
  PG un par un ou **toute une prom's / un tabagn's**, règle les quantités
  (« Tous à 0 », « Tous à 1 »), puis « Envoyer aux harpag's ». Tu peux la
  retirer tant qu'elle n'est pas traitée, et tu vois la décision (et le motif
  d'un refus).
- **Côté harpag's** (permission « Valider les listes harpag's ») : « Listes à
  valider ». Corrige les quantités (0 = retirer le PG), puis **Valider et
  buquer** : tout ou rien, un PG refusé par les règles d'argent bloque toute la
  liste et s'affiche en rouge. Avec un compte bloqué ou désactivé dans la
  liste, saisis un motif. Ou **Refuser** avec un motif.
- **Se tromper** : « Annuler la liste » dans « Déjà traitées » recrédite tout le
  monde d'un bloc.

## Justificatifs des entrées de stock

« Justificatifs » (permission « Vérifier les justificatifs des entrées de
stock ») : chaque réception d'un bar qui a coûté de l'argent arrive avec sa
pièce (ticket, facture, bon de commande) et son total TTC.

- Filtre par statut, bar et période. L'écart entre « payé selon le bon » et le
  TTC de la pièce est signalé en orange.
- **Vérifié** : la pièce correspond. **À refaire** : écris un motif, le bar le
  lira et enverra une autre pièce. « Annuler cette décision » remet la pièce
  à vérifier.
- **Ticket perdu** : le motif donné par le bar s'affiche ; à toi de juger.
- **Liste (CSV)** et **Pièces de la période (ZIP)** : l'archive contient un
  dossier par bar et le CSV, à donner tel quel à la compta.
- Les pièces sont gardées 10 ans.

Côté bar : sur l'écran Réception, joins la photo (le téléphone ouvre
l'appareil photo) et tape le total TTC ; ou coche « ticket perdu » avec un
motif. Un bon enregistré sans pièce se complète avec « Joindre une pièce ».

## Carte bleue de l'asso

Réservé aux séries de l'asso (compte Asso). Deux permissions : « Déclarer une
dépense à la carte bleue » (tout harpag's de l'asso) et « Gérer la carte bleue »
(le trésorier).

0. **Retour de la carte** : celui qui rend la carte clique « Elle est rendue » ; le trésorier voit « Retours à valider » (nombre et total des dépenses déclarées), vérifie les pièces et clique « Valider la saisie » : le prêt est clos. Bouton « Rouvrir » en cas d'erreur.
0. **Plusieurs cartes** : le trésorier ajoute les cartes de l'asso (nom et 4 derniers chiffres) ; avec plusieurs cartes, on choisit la carte à prêter, celle d'une dépense et celle d'un relevé. Le rapprochement ne mélange pas les cartes.
1. **Qui a la carte** : le trésorier la prête (« La prêter à… »), puis clique
   « Elle est rendue ». « Annuler le retour » rattrape un clic de trop.
2. **Déclarer une dépense** (depuis le téléphone) : montant, date, commerçant,
   motif, budget, et la photo du ticket. Sans ticket : « ticket perdu » avec un
   motif. « Retirer » rattrape une erreur (impossible si la dépense est déjà
   au relevé ou si la pièce est vérifiée).
3. **Vérifier les pièces** (trésorier) : « Pièce vérifiée » ou « À refaire »
   avec un motif que le déclarant lira ; chaque décision s'annule.
4. **Relevé bancaire** : onglet « Relevé bancaire ». Télécharge le modèle CSV
   (Date, Libellé, Montant), colle les débits de ta banque, regarde l'aperçu,
   importe. Les débits sont rapprochés tout seuls des dépenses (même montant,
   date à moins de 3 jours : réglage `carte_bleue.tolerance_jours`). Le reste
   se rapproche à la main ou se défait.
5. **Les trois alertes** : débits sans dépense déclarée, dépenses absentes du
   relevé, montants différents.
6. **Budgets** : une enveloppe par service ou projet, avec ce qui est dépensé
   et ce qui reste.
7. **Exports** : dépenses (CSV), relevé (CSV), et l'archive ZIP des pièces de
   la période avec les deux CSV, à donner tels quels à la compta.

## Emprunter la carte bleue (n'importe quel PG)

Quand le trésorier te prête la carte, ton accueil affiche « Tu as la carte
bleue de l'asso » : déclare chaque achat avec la photo du ticket, puis clique
« Elle est rendue ». Pas besoin de rôle.

## Contestations

- **Le PG** : « Mes buquages » (lien sous ses derniers mouvements : 5 affichés, « Afficher plus » jusqu’à 15, puis ce lien),
  il dit pourquoi, il est prévenu par mail de la réponse et la lit dans MyTBK.
- **Le trésorier** (permission Trésorerie) : écran « Contestations », une liste
  par compte avec les retards. « Accepter » annule le buquage (contre-écriture),
  « Refuser » demande une réponse, « Rouvrir » rattrape un refus.
- **Le zident d'un service** (permission « Voir et contester les buquages que les
  harpag's font pour son service ») : prévenu par mail, il voit les buquages
  faits au nom de son service dans « Buquages pour mon service » et peut en
  contester un.

## Pour les développeurs

Logique : `app/Domaines/Harpags/` (`SuiviDesBars`, `BuquagesDeService`, `ListesDeBuquage`, `Negatss`) `app/Domaines/Justificatifs/`, `app/Domaines/CarteBleue/` et `app/Domaines/Contestations/`. Écrans :
`app/Livewire/Harpags/`. Tests : `tests/Feature/Harpags/`.
