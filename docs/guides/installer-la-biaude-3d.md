# Installer la biaude 3D (à faire une fois par serveur)

La page « Ma Biaude » (depuis Ressources) a besoin de fichiers qui ne sont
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
| `poche-bas-gauche.webp` | Image d'exemple de la poche du bas gauche (côté cœur, à droite quand on regarde la biaude de face) | non : la poche commence grise |
| `poche-bas-droite.webp` | Image d'exemple de la poche du bas droite | non : la poche commence grise |
| `icone-fanal.webp` | Icône du bouton « Fanals » (carrée) | non : une pastille noire |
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
sudo install -o www-data -g www-data -m 640 biaude.glb zados.webp col.webp rallonge.webp poche-bas-gauche.webp poche-bas-droite.webp icone-fanal.webp storage/app/private/biaude/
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
(`resources/js/biaude/geometrie.js` ; les dimensions de la moutarde et du zados sont
en tête de ce fichier). Les fanals, les galons et les couleurs des manches comptent
sur une grille de 85 rangs de 73 points par manche (en tête de
`resources/js/biaude/coutures.js`).

## Ajouter le blason d'une région

1. Prendre un dessin libre (domaine public, CC BY ou CC BY-SA, par exemple sur Wikimedia
   Commons) et le poser dans `resources/blasons/<clé de la bande>.svg` ou `.png` (les clés
   sont dans `app/Domaines/Biaude/Bandes.php`).
2. Ajouter sa ligne dans `app/Domaines/Biaude/Blasons.php` (auteur, licence, nom du
   fichier sur Commons) et dans `resources/blasons/LICENCES.md`. La page affiche ce
   crédit : la licence le demande.
3. `npm run build`. Un test vérifie que chaque dessin a son crédit.

## Ajouter un style de galon, un drapeau ou une place

Les noms sont dans `app/Domaines/Biaude/Galons.php`. Avec la même clé : le dessin d'un
style va dans `resources/js/biaude/rubans.js` (`STYLES`, un motif qui se répète tous
les 32 pixels), un drapeau dans `drapeaux.js`, une place dans `galons.js`. Un test
vérifie que chaque nom a son dessin.

## Changer une zone de « Remplir le gris »

Les zones (nom et côté) sont dans `app/Domaines/Biaude/Zones.php`, leurs bords sur le
modèle dans `resources/js/biaude/zones.js`. Une zone recoupe le panneau du modèle
(`back`, `left_l` ou `front_r`) entre des bords droits ; ailleurs, elle s'arrête à la
couture. Une nouvelle zone s'ajoute aussi dans `Apparences::PIECES` et dans `TAILLES`
(`tissus.js`).

## Le mannequin et l'abbaye (mode « Admirer »)

Ils sont **dans le dépôt**, rien à déposer. Le mannequin (`resources/biaude/mannequin.json`)
est calculé par `resources/biaude/mannequin.py` : pour changer sa tenue, modifier le script
puis `python3 resources/biaude/mannequin.py resources/biaude/mannequin.json` (il faut
`numpy`). Le numéro de matière de chaque partie est lu par `GRAIN` dans
`resources/js/biaude/nuanceurs.js`. L'abbaye est dessinée par `resources/js/biaude/abbaye*.js`.

## Le Zagrisoscope

Rien à installer après la migration. Un admin peut l'éteindre (réglage
`modules.zagrisoscope`) et donner à un rôle la permission « Retirer du Zagrisoscope une
biaude qui n'y a pas sa place ». La caméra (« Chez moi ») demande un site en HTTPS.
