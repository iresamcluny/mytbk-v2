# Installer la biaude 3D (à faire une fois par serveur)

La page « Ma biaude en 3D » (depuis Ressources) a besoin de fichiers qui ne sont
**pas dans le dépôt** : il est public, et leur licence interdit de les
redistribuer (modèle 3D acheté, polices). Tant que le modèle n'est pas déposé, la
page affiche « La biaude n'est pas encore installée ».

## Les fichiers

| Fichier | Rôle | Obligatoire |
|---|---|---|
| `biaude.glb` | Le modèle 3D de la blouse | oui |
| `zados.webp` | Zados d'exemple | non : le dos commence vide |
| `col.webp` | Col de prom's d'exemple | non |
| `rallonge.webp` | Rallonge d'exemple | non |
| `bronco.ttf` | Police de la buque | non : une police libre la remplace |
| `forte.otf` | Police de la fam's | non : une police libre la remplace |

**Polices, avant de les déposer** : Bronco est gratuite pour un usage personnel
seulement, Forte est une police de Microsoft. Ne les mets que si l'asso a la
licence. Sinon, chaque PG peut importer sa propre police dans la page.

## Les déposer depuis le site (le plus simple)

Admin (droit « réglages avancés ») : menu Administration, **Biaude en 3D (fichiers)**
(`admin/biaude`). Pour chaque fichier : choisir, **Déposer**. On peut remplacer ou
retirer (deux appuis, avec « Annuler »). Le site contrôle le contenu, pas le nom :
le modèle doit commencer par « glTF », les polices doivent être des `.ttf` ou
`.otf`, les images sont ré-encodées en WebP. La taille maximum se règle dans
Réglages (`biaude.fichier_max_mo`, 10 Mo, 12 Mo au plus).

**Limites du serveur** : le modèle fait environ 2,3 Mo, donc il faut que PHP et
nginx acceptent plus que leurs valeurs d'origine (PHP : `upload_max_filesize` = 2M
refuse le modèle). La VM prévue (`vm/cahier-des-charges-vm-mytbk.md`) a déjà
`upload_max_filesize=20M`, `post_max_size=25M` et `client_max_body_size 20M` ; sur un
autre serveur, il faut les régler, sinon l'envoi est refusé avant d'arriver au site.

## Les déposer à la main (autre possibilité)

Sur le serveur, dans le dossier du site :

```bash
sudo install -d -o www-data -g www-data storage/app/private/biaude
sudo install -o www-data -g www-data -m 640 biaude.glb zados.webp col.webp rallonge.webp storage/app/private/biaude/
```

Rien à relancer : recharge la page. Une mise à jour du site ne touche pas à ce dossier.

## Changer le modèle ou un exemple

Remplace le fichier en gardant son nom : les navigateurs prennent le nouveau tout
seuls (l'adresse contient la date du fichier). Le modèle doit être un `.glb` en
mètres, debout (y vers le haut), le devant vers z positif. Le code reconnaît les
parties à leur nom : les manches contiennent `sleeve` (`sleeve_tube_l` et
`sleeve_tube_r`, « l » = côté cœur), le col `collar`, les revers `revers_l` et
`revers_r`, les poches `pocket_l`, `pocket_r` et `pocket_chest`. La
moutarde, le zados, le col et la rallonge se calculent sur sa forme
(`resources/js/biaude/geometrie.js` ; les hauteurs de la moutarde et du zados sont
en tête de ce fichier). Les fanaux et les couleurs des manches comptent
sur une grille de 85 rangs de 73 points par manche (en tête de
`resources/js/biaude/coutures.js`).

## Ajouter le blason d'une région

Dans `resources/js/biaude/blasons.js` : une fonction qui dessine l'écu, et une ligne
dans `BLASONS` avec la clé de la bande (`app/Domaines/Biaude/Bandes.php`).
