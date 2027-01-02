# Gérer les amphis

Pour le **gestionnaire d'amphi** (et pour l'admin qui prépare le terrain).

## Mettre en place (admin iresam, une fois)

1. Crée un rôle (par exemple « Gestionnaires d'amphi ») et autorise-y la permission **Gérer les amphis** (voir `creer-un-role.md`). Donne-la au niveau chef², puis aux niveaux voulus.
2. Dans le menu : mode service, puis **Gérer les amphis**. Crée l'amphi et choisis son rôle gestionnaire. Un rôle peut gérer plusieurs amphis. Sans rôle, l'amphi n'est géré que par les admins.

## Ouvrir une plage

**Gérer les amphis**, puis « Ouvrir une plage » : amphi, jour, heures (à l'heure de l'école). Les PG voient aussitôt les créneaux libres dans **Amphis** (menu de tout le monde). Hors plage, rien n'est réservable.

## Modifier ou reporter une plage

Sur la page de la plage, **Modifier ou reporter** : amphi (donc le lieu), jour, heures, titre. Quand le début change, les créneaux réservés suivent (même écart avec le début) ; décoche « décaler aussi les créneaux réservés » pour seulement élargir ou raccourcir la plage. Les personnes dont le lieu ou l'heure change sont prévenues, avec ta raison si tu en donnes une. Rien n'est annulé : si un créneau ne tient plus, la modification est refusée. Après un changement de lieu ou d'heure, **Prévenir ces PG** redevient disponible.

## Suivre les réservations

Un clic sur la plage ouvre l'**ordre de passage** : confirmer, déplacer (sur un autre créneau libre, même d'une autre plage de l'amphi), annuler avec une raison que la personne lira. Chaque changement envoie un mail. **Rétablir** défait une annulation tant que le créneau est libre. « Annuler la plage » annule tout (même raison pour tous) et se défait en la rouvrant.

## Les PDF

- Le PG envoie son PDF jusqu'à **10 minutes avant le début de la plage** ; ensuite c'est toi qui peux encore en ajouter ou en remplacer un, depuis la plage.
- **Tous les PDF (zip)** : un seul téléchargement, fichiers numérotés dans l'ordre de passage, avec la liste.
- Les PDF sont **effacés 7 jours après la plage**. Télécharge ce qu'il te faut avant.

## Le jour J : la projection

Sur le PC de l'amphi, ouvre la plage puis **Projection**. L'ordre de passage est à gauche, le PDF au centre. **Suivant** / **Précédent** ou les flèches du clavier (le clavier ne marche plus si le focus est dans le PDF : clique à côté). Si le PDF ne s'affiche pas dans le cadre, « Ouvrir dans un onglet ».

## Réglages (admin → Réglages → Amphis)

Durées minimale et maximale d'un créneau, pas, créneaux par personne et par plage, délai de dépôt du PDF, délai d'annulation, taille maximale, conservation, fuseau horaire.

## Pour les développeurs

Logique : `app/Domaines/Amphis/` (`Amphis` = règles, `DepotsPdf` = fichiers, `DroitsAmphis` = qui gère quoi, `Horloge` = heures de l'école). Écrans : `app/Livewire/Amphis/`. Tests : `tests/Feature/Amphis/`. Les instants sont en UTC en base ; passe toujours par `Horloge` pour lire ou taper une heure. Fausses données : `AmphisSeeder` (`amphis@example.test` / `password`).
