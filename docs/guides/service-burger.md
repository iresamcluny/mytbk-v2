# Le service burger (commandes à tickets)

Le service burger prend des commandes au comptoir, les fait passer en cuisine
et prévient le client. Chaque commande est payée par un buquage au moment où
le comptoir la valide : le client est débité, et remboursé si elle est annulée.

## Mettre en place (une seule fois, par l'admin)

1. `admin/pians` : sur le pian's du burger, bouton **« Prend des commandes »**.
   Le préfixe des tickets est la première lettre du nom (burgers → `B-001`).
   Pour revenir en arrière : **« Ne plus prendre de commandes »**, une fois le
   service terminé (aucun ticket en cours). L’historique est gardé.
2. Les burgers eux-mêmes sont des **consos du pian's** : `service/consos`.
3. Les **options** (« sans oignon », « + bacon ») : `service/commandes/options`.
4. Attribuer les permissions au rôle du service (`roles/<rôle>`) :

| Permission | Pour qui | Donne |
|---|---|---|
| `prendre_commande` | le comptoir | prendre une commande, l'annuler avant la préparation |
| `cuisine` | la cuisine | faire avancer les tickets, ruptures, écran public, bilan |
| `gerer_produits` | le chef du service | options de la carte, ruptures |
| `annuler_hors_delai` | un responsable | valider (par PIN) l'annulation d'un ticket déjà en préparation |

## Pendant le service

- **Comptoir** (mode service, `service/commandes`) : choisir le client, toucher les
  burgers, choisir les options, **Commander**. Le ticket s'affiche (B-042). « Annuler »
  juste après rembourse aussitôt.
- **Cuisine** (`service/commandes/cuisine`) : quatre colonnes, un appui fait avancer
  (à faire, en préparation, prête, retirée). « Revenir » défait une étape. Le chrono passe à
  l'orange puis au rouge (l'attente est toujours écrite en minutes). L'écran se met à jour
  tout seul toutes les 5 secondes.
- **Rupture** : dans la cuisine, un burger ou une option épuisés disparaissent de la prise
  de commande. Les tickets déjà pris ne changent pas.
- **Annuler** un ticket : avant la préparation, le comptoir ou la cuisine suffisent. Après,
  il faut le PIN d'un responsable (`annuler_hors_delai`) et un motif. Un ticket déjà retiré
  ne s'annule plus ici : c'est la contestation ou le trésorier.
- **Fermer le service** : plus de commande, les tickets en cours se terminent.
- **Clôturer le service** (fin de soirée) : ferme, et range les tickets restants dans « Retirée », sans
  remboursement. Une commande jamais servie s'annule avant.
- **Écran des numéros prêts** (facultatif) : la cuisine crée une adresse secrète à ouvrir
  sur l'écran de la salle. Il ne montre que des numéros, jamais un nom. « Changer l'adresse »
  coupe l'ancienne, « Couper » supprime l'écran.

## Côté client

Sur l'accueil MyTBK, le bloc **« Mes commandes »** suit le ticket (en attente, en préparation,
prête, retirée) et se met à jour seul. La page `mes-commandes` garde l'historique.
Un client ne passe pas commande lui-même : c'est le comptoir.

## Après le service

`service/commandes/bilan` (bouton « Bilan » de la cuisine) : tickets, encaissé, remboursé,
ce qui s'est vendu avec les options, annulations et motifs, attente moyenne. On remonte les
jours précédents un par un. La journée change à `commandes.heure_nouveau_jour` (5 h par
défaut) : un service qui finit à 2 h reste dans la journée de la veille, et les numéros de
ticket repartent à 001.

## Réglages (admin, thème « Commandes »)

`commandes.articles_max`, `heure_nouveau_jour`, `attente_orange_minutes`,
`attente_rouge_minutes`, `retirees_visibles_minutes`, `suivi_termine_minutes`.

## Limites actuelles

Pas de notification sur le téléphone du client (il regarde l'accueil ou l'écran de la salle) ;
mise à jour par rafraîchissement toutes les 5 secondes ; les options ne sont pas limitées à
certains burgers ; une rupture ne touche pas les caisses des bars.
