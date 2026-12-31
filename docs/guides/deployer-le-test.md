# Déploiement automatique du site de test

Deux branches, deux serveurs, deux jeux de bases qui ne se mélangent jamais :

| Branche | Serveur | Mise à jour |
|---|---|---|
| `dev` | test (https://dev-mytbkv2.iresam.net) | toute seule |
| `main` | prod (https://mytbkv2.iresam.net) | à la main (`mytbk-maj-prod`, [guide](ouvrir-le-site-en-production.md)) |

On travaille sur une branche partie de `dev`, fusionnée dans `dev` par une pull request.
Quand le test est bon, une pull request `dev` → `main` livre la prod.

Le site de test se met à jour **tout seul** après chaque fusion dans `dev`, une fois la CI verte. C'est la VM qui **tire** le code : aucun accès
entrant depuis GitHub, aucun secret dans GitHub ni dans le dépôt (le dépôt est public,
la lecture est anonyme).

Les fichiers de `deploiement/` sont **les mêmes** que ceux installés sur la VM
(`/usr/local/bin/mytbk-maj-test`, `/etc/systemd/system/mytbk-maj-test.{service,timer}`).
Si on change l'un, on change l'autre.

## Comment ça marche

Un minuteur systemd lance `deploiement/mytbk-maj-test` toutes les 2 minutes, en `www-data`. Le script :

1. récupère `dev` ; si c'est déjà le commit en place (`HEAD`), il s'arrête ;
2. interroge GitHub : le contrôle « tests » de la CI de ce commit doit être **vert** (« debordements », plus long, ne retarde pas le déploiement ; il reste exigé avant la fusion).
   CI pas finie ou GitHub injoignable : il réessaiera au prochain passage.
   CI rouge : il note une fois « REFUSÉ » dans le journal et le test reste sur l'ancien commit ;
3. met le site en maintenance, passe `dev` sur le nouveau commit,
   `composer install` (**avec** les dépendances de dev : les seeders de fausses données ont besoin de Faker),
   `npm ci && npm run build` ;
4. lance `php artisan migrate --force` (**jamais** de `migrate:fresh` ni de seed : les données de test restent),
   `php artisan optimize`, `queue:restart`, remet le site en ligne ;
5. note `début …` puis `déployé …` dans `/var/log/mytbk-deploiement.log`.

**Le code se met à jour, pas les données de test.** Une modification des seeders (nouveau faux
compte, adresse fixe, fausses données) n'arrive **pas** dans la base de test déjà remplie : seules
les migrations sont jouées. Pour l'avoir, soit on crée ou corrige la donnée à la main sur la VM
(`php artisan tinker`), soit on repart de fausses données (voir « Au quotidien »).

Le dossier personnel du script est `/var/lib/mytbk-deploiement` (caches de Composer et npm,
fichier `dernier-refus`) : celui de `www-data` (`/var/www`) n'est pas inscriptible.

**Si une étape échoue** (Composer, npm, migration…), le script s'arrête : le site **reste en
maintenance** et le journal montre un `début …` sans `déployé …`. Le commit fautif n'est pas
rejoué en boucle (il est déjà en place). Le détail de l'erreur est dans
`journalctl -u mytbk-maj-test.service`. Corriger sur `dev` : le prochain commit vert se déploie
seul et remet le site en ligne.

## Installation (une seule fois, sur la VM, en admin)

```bash
cd /var/www/mytbk
sudo install -m 755 deploiement/mytbk-maj-test /usr/local/bin/mytbk-maj-test
sudo cp deploiement/mytbk-maj-test.service deploiement/mytbk-maj-test.timer /etc/systemd/system/
sudo install -d -o www-data -g www-data /var/lib/mytbk-deploiement
sudo touch /var/log/mytbk-deploiement.log && sudo chown www-data:www-data /var/log/mytbk-deploiement.log
sudo systemctl daemon-reload
sudo systemctl enable --now mytbk-maj-test.timer
```

Prérequis : le dossier `/var/www/mytbk` est un dépôt git (SHA-256) dont `origin` est
`https://github.com/iresamcluny/mytbk-v2`, appartenant à `www-data` (voir le cahier des charges de la VM, § 7 bis),
avec `php`, `composer`, `node`/`npm`, `curl` et `python3` installés, et un `.env` déjà en place (il n'est jamais écrasé).

> Le script `/usr/local/bin/mytbk-maj-test` est une **copie** : pour le mettre à jour après un
> changement du dépôt, refaire la ligne `install` (et la ligne `cp` + `daemon-reload` pour les fichiers systemd).

## Compression (une seule fois, sur la VM, en admin)

nginx ne compresse par défaut que le HTML. Sans ce réglage, les CSS et les JavaScript partent
en clair (environ 900 ko au lieu de 200 ko à la première visite) : c'est le plus gros frein du
site sur un téléphone.

```bash
sudo cp /var/www/mytbk/deploiement/nginx-mytbk-compression.conf /etc/nginx/conf.d/
sudo nginx -t && sudo systemctl reload nginx
```

Vérifier, depuis n'importe quel poste (la réponse doit contenir `content-encoding: gzip`) :

```bash
curl -s -D - -o /dev/null -H 'Accept-Encoding: gzip' https://dev-mytbkv2.iresam.net/livewire-f7cb5632/livewire.min.js | grep -i content-encoding
```

(Le nom `livewire-…` change d'une installation à l'autre : le reprendre dans le code source de la
page de connexion.) La future prod demande le même fichier.

## Au quotidien

- Voir l'état : `systemctl status mytbk-maj-test.service`, `tail /var/log/mytbk-deploiement.log`.
- Forcer un passage tout de suite : `sudo systemctl start mytbk-maj-test.service`.
- Site resté en maintenance après un échec, sans attendre un nouveau commit : corriger la cause
  (voir `journalctl`), puis `cd /var/www/mytbk && sudo -u www-data php artisan up`.
- **Repartir de fausses données** (efface **tout** le contenu de la base de test, jamais en prod) :
  à la main, `cd /var/www/mytbk && sudo -u www-data php artisan migrate:fresh --seed --force`.
  Le script ne le fait jamais tout seul.
- Lancer `php artisan tinker` en `www-data` : donner un dossier personnel inscriptible,
  `cd /var/www/mytbk && sudo -u www-data HOME=/var/lib/mytbk-deploiement php artisan tinker`.
- **Charger les vraies données de l'ancien Buqueur** + comptes de démo : voir `docs/guides/charger-les-vraies-donnees-sur-le-test.md`.
- Mails (config SMTP, test d'envoi, mails qui ne partent pas) : voir `docs/guides/envoyer-des-mails.md`.
- Pause : `sudo systemctl stop mytbk-maj-test.timer` (reprise : `sudo systemctl start mytbk-maj-test.timer`).

La prod n'utilise **pas** ce script : mise à jour à la main depuis `main`, avec `deploiement/mytbk-maj-prod`
(sauvegarde exigée avant). Le dossier `deploiement/` contient aussi le worker de la file (`mytbk-file.service`),
le cron (`mytbk-cron`), la sauvegarde des deux bases (`mytbk-sauvegarde`) et la rotation des journaux
(`logrotate-mytbk`). Tout est dans [ouvrir-le-site-en-production.md](ouvrir-le-site-en-production.md).
Contrôle d'un serveur, test compris : `php artisan mytbk:verifier-installation --test`.
