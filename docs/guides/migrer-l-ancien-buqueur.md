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

À faire **quelques jours avant**, sur une copie récente de l'ancienne base, puis
à refaire le jour J sur la copie finale. À lancer avec le même utilisateur que
le site (`sudo -u www-data` sur la VM), depuis le dossier du site.

```bash
php artisan mytbk:migrer-buqueur --csv=complement.csv \
  --annuaire=boquettes-data.php --foys=foys --volume-fut-cl=3000
```

L'**historique** (tous les buquages) est repris à chaque fois. L'ancienne base note
ses heures sans fuseau : la commande suppose l'heure de Paris. Vérifier sur le
serveur de l'ancien Buqueur (`SELECT NOW(), UTC_TIMESTAMP();`) et, s'il est en
UTC, ajouter `--fuseau=UTC`.

Rien n'est enregistré. La commande peut durer **plusieurs minutes** sans rien
afficher (chaque mot de passe en clair de l'ancienne base est haché) : ne
l'interromps pas. Lis le rapport :

- **PG créés, pian's créés** : les mêmes nombres que dans l'ancienne base
  (`SELECT COUNT(*) FROM pg` et `FROM users` dans `buqueurv5`) ;
- **le tableau des totaux**, une ligne par compte (Asso, MP) : « Somme de
  l'ancienne base (SQL) », « Total repris (arrondi) » et « Total nouveau
  journal » doivent être **égaux**, à quelques centimes d'arrondi près pour la
  première colonne (un écart plus grand est écrit en avertissement) ;
- **Historique repris** : lignes, dépensé et litres par compte. « Lignes lues »
  doit être égal à `SELECT COUNT(*) FROM buquage`. Les lignes d'un PG qui n'existe
  plus ne sont pas reprises ;
- **Sous le découvert** : comptes repris plus bas que le négatif autorisé
  (repris tels quels, voir [decisions.md](../decisions.md)) ;
- les **avertissements** (lignes du CSV ignorées, mails en double ou invalides,
  identités en double) : à corriger dans le CSV, ou à accepter.

La dernière ligne doit être `Essai réussi. Relance avec --confirmer pour enregistrer.`

## 4. Migration réelle (jour J)

Dans cet ordre :

1. **Arrêter l'ancien Buqueur** (plus aucun buquage ni rechargement), puis
   seulement refaire le dump et le recharger (§ 1) : sinon les soldes bougent
   entre la copie et la bascule.
2. Mettre le nouveau site en maintenance : `php artisan down`.
3. **Sauvegarder les deux bases** du nouveau site (`mytbk` et `mytbk_mp`) :
   `sudo /usr/local/bin/mytbk-sauvegarde` (voir
   [ouvrir-le-site-en-production.md](ouvrir-le-site-en-production.md)).
4. Refaire l'essai à blanc (§ 3), relire les totaux.
5. Lancer pour de vrai, puis contrôler :

```bash
php artisan mytbk:migrer-buqueur --csv=complement.csv \
  --annuaire=boquettes-data.php --foys=foys --volume-fut-cl=3000 --confirmer
php artisan mytbk:verifier-soldes
```

Attendu : `Migration enregistrée.`, puis `Asso : aucun écart.` et `MP : aucun écart.`

6. Remettre le site en ligne : `php artisan up`.

Tout est fait dans une transaction : si les totaux ne correspondent pas ou
si une erreur survient, rien n'est enregistré.

### Si ça se passe mal

| Ce que tu vois | Ce qu'il faut faire |
|---|---|
| Une erreur, puis `Rien n'a été enregistré.` | Corriger la cause (fichier introuvable, pian's du foy's absent…) et relancer : la base n'a pas changé. |
| La commande est coupée en route (terminal fermé, serveur redémarré) | Relancer : rien n'était enregistré. |
| `La migration a déjà été faite` | C'est fait : ne rien relancer. Contrôler avec `mytbk:verifier-soldes`. |
| `une migration précédente s'est arrêtée au milieu` | Très rare : le serveur est tombé pendant l'enregistrement. Restaurer la sauvegarde de l'étape 3 (les **deux** bases), puis relancer. |
| Les totaux ne correspondent pas | Rien n'est enregistré. Ne pas ouvrir le site ; garder le rapport et demander à l'I-Resam. |

Le rapport ne contient ni nom ni solde individuel : il peut être copié dans un
message.

## 5. Après

- Archiver les anciennes prom's : voir [archiver-les-anciennes-proms.md](archiver-les-anciennes-proms.md).
- Créer les rôles des bars et y mettre les PG (voir [créer un rôle](creer-un-role.md)).
- Rien à faire pour la connexion : chacun entre avec son ancien identifiant et
  son ancien mot de passe (ou son mail, une fois ajouté dans « Mon compte »).
  Seule l'empreinte du mot de passe est gardée.
- Un PG sans mail (pas de ligne dans le CSV) qui a oublié son mot de passe : un
  gestionnaire de comptes ouvre sa fiche (Comptes PG), saisit son adresse dans
  « Mail et accès » puis clique « Renvoyer le mail d'accès ». Le PG reçoit un
  lien pour choisir son mot de passe.
- `mytbk:preparer-test` (comptes de démo) est réservée au site de test : elle
  est refusée en prod.
- Archiver l'ancienne base hors du serveur web, puis la supprimer de MariaDB
  (`DROP DATABASE buqueurv5`), de même pour `buqueurfoysv5`, et supprimer
  `boquettes-data.php` et le CSV (vraies données).
