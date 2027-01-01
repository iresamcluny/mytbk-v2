# Ouvrir le site en production

Liste à cocher, dans l'ordre. Chaque ligne : la commande, puis ce qu'on doit voir.
Tout se lance sur la VM, dans `/var/www/mytbk`, **avec l'utilisateur du site**
(`sudo -u www-data …`), jamais en root (sauf quand `sudo` seul est écrit).
Détails : [deployer-le-test.md](deployer-le-test.md), [migrer-l-ancien-buqueur.md](migrer-l-ancien-buqueur.md),
[envoyer-des-mails.md](envoyer-des-mails.md), [brancher-helloasso.md](brancher-helloasso.md).

## A. Avant (une à deux semaines)

- [ ] **Le `.env` de prod** (copie de `.env.example`, lignes « Sur un serveur ») :
  `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://…`, `TRUSTED_PROXIES=<IP du proxy IIS>`,
  `SESSION_SECURE_COOKIE=true`, `LOG_STACK=daily`, `LOG_LEVEL=info`, `QUEUE_CONNECTION=database`,
  `MAIL_*` du relais, `DB_*` (deux bases : `DB_DATABASE` et `DB_MP_DATABASE`).
  `sudo chown www-data:www-data .env && sudo chmod 600 .env`
- [ ] **Les clés, créées une seule fois** : `php artisan key:generate` (APP_KEY),
  `php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"` → `MYTBK_PIN_CLE`, `php artisan webpush:vapid`.
  **Les recopier tout de suite dans le coffre de l'I-Resam** (voir § E « Si on perd une clé »).
- [ ] **Les deux bases** : `sudo mariadb -e "CREATE DATABASE mytbk; CREATE DATABASE mytbk_mp;"` (+ l'utilisateur
  du `.env` avec tous les droits sur les deux), puis `php artisan migrate --force` → `DONE` partout, aucune erreur.
- [ ] **Le code** : `composer install --no-dev --optimize-autoloader && npm ci && npm run build && php artisan optimize`.
  Pas de `storage:link` : aucun fichier envoyé n'est public, tout passe par le site.
- [ ] **Tailles d'envoi** (photos de téléphone, PDF d'amphi : jusqu'à 12 Mo) : PHP-FPM `upload_max_filesize=20M`,
  `post_max_size=25M` ; nginx `client_max_body_size 25m;` ; IIS : limite de requête ≥ 25 Mo (30 Mo d'origine).
  `php-fpm8.4 -i | grep -E "upload_max|post_max"` → `20M` et `25M`. Sans ça : « envoi impossible » sans explication.
- [ ] **Compression nginx** : `deploiement/nginx-mytbk-compression.conf` (voir deployer-le-test.md).
- [ ] **File d'attente** : `sudo cp deploiement/mytbk-file.service /etc/systemd/system/ && sudo systemctl daemon-reload
  && sudo systemctl enable --now mytbk-file` → `systemctl is-active mytbk-file` répond `active`.
- [ ] **Cron et sauvegarde** : `sudo install -m 755 deploiement/mytbk-sauvegarde deploiement/mytbk-maj-prod /usr/local/bin/`,
  `sudo cp deploiement/mytbk-cron /etc/cron.d/mytbk`, `sudo cp deploiement/logrotate-mytbk /etc/logrotate.d/mytbk`,
  `sudo install -d -o www-data -g www-data /var/lib/mytbk-deploiement`,
  `sudo touch /var/log/mytbk-deploiement.log && sudo chown www-data:www-data /var/log/mytbk-deploiement.log`.
- [ ] **Une sauvegarde, et une restauration d'essai** : `sudo /usr/local/bin/mytbk-sauvegarde` →
  `sudo ls /var/backups/mytbk/*/` montre `mytbk.sql.gz`, `mytbk_mp.sql.gz`, `storage-app.tar.gz`, `env`.
  Recharger les deux dumps dans des bases d'essai une fois (§ E) : une sauvegarde jamais restaurée ne compte pas.
  Faire partir une copie **hors de la VM** chaque jour (elle contient les clés : coffre chiffré).
- [ ] **L'admin** : `php artisan mytbk:creer-admin-iresam <ton mail>` → « Mot de passe oublié » sur la page de connexion
  (le mail reçu prouve que l'envoi marche), se connecter, accepter la charte.
- [ ] **Mail** : envoi d'essai (envoyer-des-mails.md) → reçu. **HelloAsso** : brancher-helloasso.md, un paiement d'1 €.
- [ ] **Répétition de la migration** sur une copie de l'ancienne base (migrer-l-ancien-buqueur.md, § 3, essai à blanc)
  → `Essai réussi`, totaux égaux. Noter la durée.
- [ ] **Contrôle général** : `php artisan mytbk:verifier-installation` → `Installation prête : aucune erreur`.
  Chaque ligne `[ERREUR]` dit quoi corriger. Dans un navigateur : la page de connexion a son style, et son code
  source ne contient que des adresses `https://` (sinon `TRUSTED_PROXIES` ou les en-têtes d'IIS sont faux).
- [ ] **Papier prêt** : imprimer la fiche et la feuille de secours de chaque bar (Outils → Secours de la caisse).

## B. Jour J (le matin, pas un soir de bar)

- [ ] Annoncer l'heure de coupure. **Arrêter l'ancien Buqueur** (plus aucun buquage), puis faire son dump final.
- [ ] `php artisan down --retry=30` → le site affiche la page de maintenance.
- [ ] `sudo /usr/local/bin/mytbk-sauvegarde` → une ligne `sauvegarde … faite` dans `/var/log/mytbk-sauvegarde.log`.
- [ ] Charger le dump, **essai à blanc** puis **`--confirmer`** (migrer-l-ancien-buqueur.md, § 4)
  → `Migration enregistrée.` et les trois totaux égaux pour Asso et pour MP. Garder le rapport.
- [ ] Configuration préparée sur le test : sur le test `php artisan mytbk:exporter-configuration /tmp/config.json`,
  copier le fichier, puis sur la prod `php artisan mytbk:importer-configuration config.json` (essai), `--confirmer`,
  ressaisir les réglages qu'il nomme, supprimer le fichier des deux serveurs. Puis les prom's :
  [archiver-les-anciennes-proms.md](archiver-les-anciennes-proms.md).
- [ ] `php artisan mytbk:verifier-soldes` → `Asso : aucun écart.` `MP : aucun écart.`
- [ ] `php artisan mytbk:verifier-installation` → aucune `[ERREUR]` (« Maintenance » est seulement « à voir »).
- [ ] `sudo /usr/local/bin/mytbk-sauvegarde` (l'état juste après la reprise, à garder à part).
- [ ] `php artisan up`. Se connecter avec **un ancien identifiant** : le solde affiché = celui de l'ancien Buqueur.
  Le vérifier pour 5 personnes (dont une en négatif et une avec un compte MP).
- [ ] Rôles des bars, caisses enregistrées sur les PC, consos : creer-un-role.md, enregistrer-une-caisse.md.
  Un buquage d'essai de 0,10 € sur chaque caisse, annulé ensuite.
- [ ] Supprimer de la VM le dump, le CSV et `boquettes-data.php` ; `DROP DATABASE buqueurv5`.

## C. Première soirée

- [ ] Avant l'ouverture : `php artisan mytbk:verifier-installation` → aucune erreur ; `systemctl is-active mytbk-file` → `active`.
- [ ] Quelqu'un de l'I-Resam joignable, avec un accès à la VM. Feuilles de secours sur chaque bar.
- [ ] Pendant : `tail -f storage/logs/laravel-$(date +%F).log` → pas de ligne `ERROR` en rafale.
- [ ] Le lendemain matin : `mytbk:verifier-soldes` (aucun écart), `php artisan queue:failed` (vide, ou des mails à
  comprendre), `sudo ls /var/backups/mytbk/` (la sauvegarde de 4 h 30 est là), négatifs bloqués à l'heure prévue.

## D. Ensuite : surveiller et mettre à jour

- **Que voit-on si quelque chose s'arrête ?** Rien à l'écran des PG : le cron arrêté = plus de blocage des négatifs
  ni de relecture HelloAsso ; la file arrêtée = plus de mails ni de notifications. C'est
  `php artisan mytbk:verifier-installation` qui le dit (`Cron … arrêté`, `File d'attente … worker arrêté`),
  code de sortie 1 : à lancer chaque matin, ou depuis un outil de supervision. `/up` répond 200 tant que le site démarre.
- **Mettre à jour** (le matin) : `sudo /usr/local/bin/mytbk-sauvegarde` puis
  `sudo -u www-data /usr/local/bin/mytbk-maj-prod` (branche `main`, CI verte exigée ; ou `<tag>` pour une version précise) → `déployé` puis `Installation prête`.
  Coupure d'une à trois minutes (page de maintenance qui se recharge seule ; les caisses ouvertes passent hors ligne
  et renvoient leurs ventes après). Si le script s'arrête, le site **reste en maintenance** : lire l'erreur.
- **Automatique** (à installer une fois) : `sudo install -m 755 deploiement/mytbk-maj-auto /usr/local/bin/`,
  `sudo cp deploiement/mytbk-maj-auto.{service,timer} /etc/systemd/system/ && sudo systemctl daemon-reload && sudo systemctl enable --now mytbk-maj-auto.timer`.
  Toutes les 5 min : si `main` a changé et que sa CI est verte, sauvegarde puis `mytbk-maj-prod`. **Toute fusion dans
  `main` part donc chez les utilisateurs.** Seulement entre 5 h et 11 h (heure de Paris) ;
  autre plage dans `/etc/default/mytbk-maj-auto` (`HEURES="3-7"`, ou `HEURES=` pour toute heure).
  Couper : `sudo mytbk-maj-auto arreter` (puis `reprendre` ; aussi `etat`, `maintenant`). **Avant un retour en arrière à la main, `arreter`.**
  Échec : retour seul à la version d'avant ; s'il y avait des migrations, le site reste en maintenance (§ E).
  Un commit n'est essayé qu'une fois (`/var/log/mytbk-maj-auto.log`). Les scripts de `/usr/local/bin` ne se mettent
  pas à jour seuls : les réinstaller quand ils changent.
- **Après un changement du `.env`** : `php artisan optimize && sudo systemctl restart mytbk-file`.

## E. En cas de problème

| Problème | Quoi faire |
|---|---|
| Réseau ou site coupé pendant un service | Caisse déjà ouverte : continuer, bandeau « Hors ligne », ne pas recharger la page. Sinon feuille papier, importée le lendemain (buquer-en-caisse.md). |
| Page d'erreur partout après une mise à jour | `sudo -u www-data /usr/local/bin/mytbk-maj-prod <tag précédent>` (après une sauvegarde). Si l'erreur parle d'une colonne ou d'une table : restaurer la sauvegarde d'avant la mise à jour (ci-dessous). |
| Erreur 500 juste après une commande lancée en root | `sudo chown -R www-data:www-data storage bootstrap/cache` |
| Les mails ne partent plus | `systemctl status mytbk-file`, `journalctl -u mytbk-file -n 50`, envoyer-des-mails.md |
| Un écart de soldes | Ne rien corriger à la main. Garder la sortie de `mytbk:verifier-soldes`, prévenir l'I-Resam et le trésorier. |
| La migration du jour J échoue | Rien n'est enregistré : le site reste en maintenance, **rouvrir l'ancien Buqueur** et reporter. |
| Il faut revenir à l'ancien Buqueur après ouverture | Seulement le jour même : les buquages faits sur le nouveau site sont à recopier à la main (export harpag's). Décision du bureau. |

**Restaurer une sauvegarde** (on perd tout ce qui a été fait depuis : exporter d'abord ce qui peut l'être) :

```bash
sudo -u www-data php artisan down
S=/var/backups/mytbk/<date_heure>
sudo sh -c "zcat $S/mytbk.sql.gz | mariadb mytbk && zcat $S/mytbk_mp.sql.gz | mariadb mytbk_mp"
sudo tar -xzf $S/storage-app.tar.gz -C /var/www/mytbk/storage && sudo chown -R www-data:www-data storage
sudo -u www-data php artisan mytbk:verifier-soldes   # aucun écart
sudo -u www-data php artisan up
```

Toujours les **deux** bases de la même sauvegarde : l'une sans l'autre donne des comptes MP sans PG.

**Si on perd une clé** (d'où le coffre) :

| Clé perdue | Ce qu'on perd |
|---|---|
| `APP_KEY` | Tout le monde est déconnecté, les PC de caisse sont à réenregistrer, les secrets HelloAsso des réglages sont illisibles (à retaper), les liens déjà envoyés par mail ne marchent plus. Les mots de passe et l'argent restent. |
| `MYTBK_PIN_CLE` | Tous les PIN serveur sont faux : chaque serveur refait le sien (« Mon PIN serveur »). |
| Clés VAPID | Tous les téléphones abonnés aux notifications sont perdus : chacun les réactive. |
| La base MP sans sauvegarde | Les soldes du compte 2 : irrécupérables. |
