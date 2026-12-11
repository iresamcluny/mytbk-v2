# Panneau harpag's : negat'ss et buquer pour un service

Pour les harpag's d'une série (HA pour l'Asso, HMP pour le MP). Tout se fait
en **mode service** : Accueil → « Passer en mode service » → ton rôle de série.

## Mise en place (admin iresam, une fois par série)

1. Créer le rôle de la série en **choisissant l'entité** (Asso ou MP), voir
   [Créer un rôle](creer-un-role.md).
2. Autoriser les permissions « Buquer au nom d'un service » et « Voir et
   exporter les negat'ss », puis les donner au niveau voulu (le chef² le fait).
3. Ouvrir « Buquer pour un service » en mode service avec ce rôle, et, tout en
   bas, **autoriser les services** pour lesquels la série peut buquer
   (C-vis, bb, gala…). Seuls les services de la même entité sont proposés.

## Buquer pour un service

- **Un PG** : choisis le service, cherche le PG, saisis le montant et la
  description (« Pull taille M »). Le PG voit « Harpag's (C-vis) : Pull taille M ».
- **Une liste** : télécharge le modèle CSV (`identifiant;montant;description;motif`).
  L'identifiant est « buque fam's » (exemple : `Machin 92-123`) ou le numéro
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

## Pour les développeurs

Logique : `app/Domaines/Harpags/` (`BuquagesDeService`, `ListesDeBuquage`, `Negatss`) et `app/Domaines/Justificatifs/`. Écrans :
`app/Livewire/Harpags/`. Tests : `tests/Feature/Harpags/`.
