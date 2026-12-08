# Migrer l'ancien Buqueur (buqueurv5)

À faire **une seule fois**, le jour de la bascule. Les choix (ce qui est
repris, ce qui ne l'est pas) sont dans [decisions.md](../decisions.md).

> L'ancienne base contient de **vraies données**. Ne la copie jamais dans le
> dépôt, ni en entier ni en extrait. Supprime les copies de travail une fois
> la migration vérifiée.

## 1. Charger l'ancienne base à côté de la nouvelle

Sur le serveur MariaDB de MyTBK, dans une base `buqueurv5` :

```bash
mariadb -u root -e "CREATE DATABASE buqueurv5"
zcat buqueurv5_full.sql.gz | mariadb -u root buqueurv5
```

La connexion `buqueur` (dans `config/database.php`) lit cette base. Si elle
porte un autre nom ou est ailleurs, règle `DB_BUQUEUR_DATABASE` (et
`DB_BUQUEUR_HOST`, `DB_BUQUEUR_USERNAME`, `DB_BUQUEUR_PASSWORD`) dans le `.env`.

## 2. Préparer le CSV de complément (facultatif)

Séparateur `;`, en UTF-8, une ligne d'en-tête :

```
buque;fams;promo;prenom;nom;mail
Chacal;12;225;Camille;Exemple;camille.exemple@example.test
```

Le PG est retrouvé par **buque + fam's + promo** (sans tenir compte des
majuscules). Une ligne qui ne trouve pas exactement un PG est ignorée et
signalée. Le mail est facultatif.

## 3. Essai à blanc

```bash
php artisan mytbk:migrer-buqueur --csv=complement.csv
```

Rien n'est enregistré. Lis le rapport : nombre de PG et de pian's, nombre
de comptes sous le découvert, **totaux par entité** (ancienne base et
nouveau journal doivent être égaux), avertissements.

## 4. Migration réelle

```bash
php artisan mytbk:migrer-buqueur --csv=complement.csv --confirmer
php artisan mytbk:verifier-soldes
```

Tout est fait dans une transaction : si les totaux ne correspondent pas ou
si une erreur survient, rien n'est enregistré. La commande refuse de
tourner une seconde fois.

## 5. Après

- Créer les rôles des bars et y mettre les PG (voir [créer un rôle](creer-un-role.md)).
- Ajouter le mail des PG qui n'en ont pas, pour qu'ils puissent se connecter.
- Archiver l'ancienne base hors du serveur web, puis la supprimer de MariaDB
  (`DROP DATABASE buqueurv5`).
