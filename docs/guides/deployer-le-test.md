# Déploiement automatique du site de test

Le site de test (https://dev-mytbkv2.iresam.net) se met à jour **tout seul** après chaque
fusion dans `main`, une fois la CI verte. C'est la VM qui **tire** le code : aucun accès
entrant depuis GitHub, aucun secret dans GitHub ni dans le dépôt (le dépôt est public,
la lecture est anonyme).

## Comment ça marche

Un minuteur systemd lance `deploiement/mytbk-maj-test` toutes les 2 minutes. Le script :

1. récupère `main` ; s'il n'y a rien de nouveau, il s'arrête ;
2. interroge GitHub : tous les contrôles de la CI de ce commit doivent être **verts** (sinon il attend, ou renonce si rouge) ;
3. met le site en maintenance, change de commit, `composer install --no-dev`, `npm ci && npm run build` ;
4. lance `php artisan migrate --force` (**sans** toucher aux données de test), reconstruit les caches, `queue:restart`, remet le site en ligne ;
5. note le résultat dans `/var/log/mytbk-deploiement.log`.

Si une étape échoue, le site **reste en maintenance**, le commit fautif n'est pas rejoué en boucle,
et le journal le dit. Corriger sur `main` : le prochain commit vert se déploie seul.

## Installation (une seule fois, sur la VM, en admin)

```bash
cd /var/www/mytbk
sudo install -m 755 deploiement/mytbk-maj-test /usr/local/bin/mytbk-maj-test
sudo cp deploiement/mytbk-maj-test.service deploiement/mytbk-maj-test.timer /etc/systemd/system/
sudo touch /var/log/mytbk-deploiement.log && sudo chown www-data /var/log/mytbk-deploiement.log
sudo mkdir -p storage/deploiement && sudo chown -R www-data storage
sudo systemctl daemon-reload
sudo systemctl enable --now mytbk-maj-test.timer
```

Prérequis : le dossier `/var/www/mytbk` est un dépôt git (SHA-256) dont `origin` est
`https://github.com/iresamcluny/mytbk-v2`, appartenant à `www-data` (voir le cahier des charges de la VM, § 7 bis),
avec `php`, `composer`, `node`/`npm` et `curl` installés, et un `.env` déjà en place (il n'est jamais écrasé).

> Le script `/usr/local/bin/mytbk-maj-test` est une **copie** : pour le mettre à jour après un
> changement du dépôt, refaire la ligne `install`.

## Au quotidien

- Voir l'état : `systemctl status mytbk-maj-test.service`, `tail /var/log/mytbk-deploiement.log`.
- Forcer un passage tout de suite : `sudo systemctl start mytbk-maj-test.service`.
- **Repartir de fausses données** au prochain déploiement (`migrate:fresh --seed`, efface tout) :
  `sudo -u www-data touch /var/www/mytbk/storage/deploiement/reseed`. Le fichier est supprimé après usage.
- Pause : `sudo systemctl stop mytbk-maj-test.timer`.

La prod n'utilise **pas** ce script : déploiement manuel sur tag (cahier des charges, § 7).
