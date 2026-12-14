# Envoyer des notifications poussées (téléphone, PC)

Les notifications de MyTBK (contestation, amphi, compte en négatif…) s'affichent
toujours en haut de l'accueil. Un PG peut aussi les recevoir **sur son téléphone
ou son PC**, appareil par appareil, depuis **Mon compte › Notifications**.

- Android, Windows, Mac : depuis le navigateur ou l'appli installée.
- **iPhone : seulement dans l'appli installée** (Safari › Partager › « Sur l'écran
  d'accueil », iOS 16.4 ou plus). L'encart de Mon compte l'explique.

## Brancher le push sur un serveur (une seule fois)

1. Sur le serveur, dans le dossier du site :

   ```bash
   php artisan webpush:vapid
   ```

   La commande écrit `VAPID_PUBLIC_KEY` et `VAPID_PRIVATE_KEY` dans le `.env`.
   Ajouter à la main `VAPID_SUBJECT=mailto:<adresse de contact de l'asso>`
   (sinon c'est l'adresse du site qui est donnée).
2. `php artisan config:cache` (si la config est en cache), puis redémarrer le
   worker de la file : les notifications partent par la file, comme les mails
   (guide `envoyer-des-mails.md`).
3. Dans Mon compte, le bouton « Recevoir les notifications sur cet appareil »
   apparaît. Sans clés, rien ne s'affiche et rien ne part : le push est éteint.

**Ne jamais changer les clés ensuite**, ni les mettre dans le dépôt : tous les
appareils abonnés seraient perdus (il faudrait que chacun réactive). Chaque
serveur (test, production) a ses propres clés.

## Pour un développeur

- Côté serveur : `App\Domaines\Notifications\NotificationsPush` (clés, abonner,
  désabonner, message), paquet `laravel-notification-channels/webpush`, table
  `push_subscriptions` (une ligne par appareil, donnée personnelle : export et
  anonymisation dans `Rgpd`).
- Un nouveau message simple : `$pg->notify(new Avis(TypeNotification::…, titre, texte, lien))`.
  Une notification plus riche : `via` = `$notifiable->canauxDeNotification(TypeNotification::…)`,
  un `toArray` (titre, texte, lien) et `use EnvoiParPush;`. Des tests vérifient
  que toutes les notifications le font. Le PG choisit les familles qu'il reçoit
  dans Mon compte : une nouvelle famille = un cas de `TypeNotification`.
- Côté navigateur : composant `notificationsPush` de `resources/js/appli.js`
  (abonnement), `public/sw.js` (affichage, ouverture de la page au toucher).
- Un appareil qui ne répond plus (appli désinstallée, abonnement expiré) est
  effacé tout seul au premier envoi raté.
