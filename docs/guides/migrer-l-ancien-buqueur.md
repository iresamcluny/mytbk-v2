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

## 2 bis. Reprendre aussi l'annuaire de MyTBK et les fûts du foy's (facultatif)

**Annuaire de l'ancien MyTBK** (`--annuaire=`) : le fichier
`pages/boquettes/boquettes-data.php` de l'ancien site (ou son JSON seul ;
le fichier est lu, jamais exécuté). Chaque boquette devient un **rôle sans
droit**, chaque boul'ss un **niveau** de ce rôle, chaque personne est retrouvée
parmi les PG repris par **buque + fam's**. Une personne introuvable ou en double
n'est pas reprise (le rapport donne seulement le nombre : on ne crée pas de
compte depuis un annuaire). Le téléphone, le prénom et le nom ne complètent que
les champs encore vides (le CSV du § 2 passe avant). Si un rôle du même nom
existe déjà, il est réutilisé. **À faire après** la reprise des PG : les deux
options se donnent dans la même commande.

**Fûts du foy's** (`--foys=<slug du pian's>`) : charger l'ancienne base des fûts
dans une base `buqueurfoysv5` (réglage `DB_BUQUEUR_FOYS_DATABASE`, même serveur
par défaut), comme au § 1. Chaque type de fût devient un article de stock du
bar choisi ; le stock actuel (dernier inventaire + mouvements − percussions
depuis) devient un seul mouvement d'inventaire. Le volume est lu dans la
désignation (« 30 L ») ; sinon `--volume-fut-cl=3000`, sinon laissé vide et
signalé dans le rapport (à renseigner dans Stock). La couleur et le lien
conso → fût passent sur la conso du bar qui porte **le même nom** que le fût.
Pas repris : l'historique des percussions, les types « Vide » et « Rien ».

Le pian's du foy's doit exister (créé par la migration à partir des anciens
comptes, ou à la main avant).

## 3. Essai à blanc

```bash
php artisan mytbk:migrer-buqueur --csv=complement.csv \
  --annuaire=boquettes-data.php --foys=foys --volume-fut-cl=3000
```

Rien n'est enregistré. Lis le rapport : nombre de PG et de pian's, nombre
de comptes sous le découvert, **totaux par entité** (ancienne base et
nouveau journal doivent être égaux), avertissements.

## 4. Migration réelle

```bash
php artisan mytbk:migrer-buqueur --csv=complement.csv \
  --annuaire=boquettes-data.php --foys=foys --volume-fut-cl=3000 --confirmer
php artisan mytbk:verifier-soldes
```

Tout est fait dans une transaction : si les totaux ne correspondent pas ou
si une erreur survient, rien n'est enregistré. La commande refuse de
tourner une seconde fois.

## 5. Après

- Créer les rôles des bars et y mettre les PG (voir [créer un rôle](creer-un-role.md)).
- Rien à faire pour la connexion : chacun entre avec son ancien identifiant et\n  son ancien mot de passe (ou son mail, une fois ajouté dans « Mon compte »).\n  Seule l'empreinte du mot de passe est gardée.
- Archiver l'ancienne base hors du serveur web, puis la supprimer de MariaDB
  (`DROP DATABASE buqueurv5`), de même pour `buqueurfoysv5`, et supprimer
  `boquettes-data.php` et le CSV (vraies données).
