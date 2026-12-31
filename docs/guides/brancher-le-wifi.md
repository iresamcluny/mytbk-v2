# Brancher « Mon Wi-Fi »

Un PG associe son compte Wi-Fi IRESAM, voit l'état de son accès, ses appareils
et les chiffres du réseau. MyTBK ne coupe et ne modifie aucun accès.

## Ce qu'il faut

1. **La passerelle RADIUS** de l'ancien site (dépôt `mytbk`, fichier
   `services/radius/mytbk-radius.php`), déjà posée sur le serveur RADIUS. Elle
   ne fait que lire la base. Elle doit accepter l'adresse du serveur MyTBK.
2. Dans le `.env` du serveur MyTBK (jamais dans le dépôt) :
   - `WIFI_PASSERELLE_URL` : son adresse en `https://` ;
   - `WIFI_PASSERELLE_JETON` : le même secret que côté passerelle (64 caractères au moins) ;
   - `WIFI_PASSERELLE_CERTIFICAT` : le certificat à approuver, si l'autorité est privée ;
   - `WIFI_STATS_DOSSIER` (facultatif) : le dossier où arrivent `unifi.json` et
     `router.json`, les totaux écrits chaque minute par les collecteurs de
     l'ancien site. Un relevé de plus de 15 minutes n'est pas montré.
3. `php artisan config:cache`, puis allumer le module : Réglages > Modules
   (`modules.wifi`).

## Éteindre

Remettre `modules.wifi` à 0. La page disparaît, les associations sont gardées.
