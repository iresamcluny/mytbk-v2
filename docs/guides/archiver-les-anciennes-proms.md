# Archiver les anciennes prom's

Pour ne garder que les prom's encore à l'école. Un compte archivé ne se connecte
plus et sort des recherches. **Rien n'est effacé** : solde, mouvements et rôles
restent. À faire après la reprise de l'ancien Buqueur, puis une fois par an.

1. Voir ce qui changerait, sans rien enregistrer (les prom's données sont celles qu'on **garde**) :
   `php artisan mytbk:archiver-promos Cl224 Cl225 Cl226`
2. Lire l'argent qui reste sur ces comptes : le trésorier décide quoi en faire.
   La liste se revoit ensuite dans le mode service, « Comptes des PG » : état
   « Archivé » et « Pas à zéro » (export CSV compris).
   « Solder » (droit « Buquage libre ») rend ce qui reste ou efface ce qui est
   dû, sans réactiver le compte : jamais au-delà de zéro.
   Un compte archivé avec de l'argent se réactive un par un dans « Comptes PG ».
3. Enregistrer : `php artisan mytbk:archiver-promos Cl224 Cl225 Cl226 --confirmer`
4. Revenir en arrière : `php artisan mytbk:archiver-promos --annuler --confirmer`

Restent actifs, même d'une autre prom's : les PG dont un rôle donne une
responsabilité (la commande les nomme : retire-leur le rôle d'abord si
besoin), et les comptes sans prom's (service, démo, temporaires). Un compte déjà
désactivé ou archivé ne change pas.
