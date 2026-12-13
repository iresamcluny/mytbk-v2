# Écrire un écran lisible et accessible

Les règles viennent de WCAG 2.2 niveau AA, des Human Interface Guidelines d'Apple, de Material Design et du Nielsen Norman Group. Le plan complet et l'audit sont dans `audit-et-plan.md` (dossier du projet). Ce guide est la version courte, à relire avant de faire une page.

## Couleurs et thèmes

- **Jamais de couleur en dur** (`text-zinc-500`, `bg-red-600`, `dark:…`). Utilise les jetons de `resources/css/app.css` : `text-texte`, `text-texte-doux`, `bg-surface`, `bg-surface-2`, `border-ligne`, `text-danger`, `text-succes`, `text-alerte`, `bg-asso`, `bg-mp`. Un test échoue sinon (`tests/Feature/Style/JetonsDeStyleTest`).
- Les jetons sont définis en clair et en sombre : tu n'écris jamais `dark:`.
- Une information ne passe jamais par la couleur seule : ajoute un mot ou une icône (ex. `x-pastille-compte` = point de couleur + nom du bar).
- Contraste : 4,5:1 pour le texte, 3:1 pour les icônes et bordures. `text-texte-doux` est fait pour ça, ne le grise pas davantage avec `opacity`.

## Texte

- Taille de base 16 px ; rien sous 12 px (`text-xs`) ; pas de `text-[…px]`. Tout est en rem : l'option « Taille du texte » d'Apparence agrandit tout.
- Montants et chiffres alignés : `tabular-nums`.
- **Un titre, pas de sous-titre** sauf s'il donne l'état courant. Pas de description permanente d'un bouton ou d'une tuile : le titre et l'icône suffisent.
- Garde les avertissements qui évitent une erreur (« irréversible », « il ne sera plus affiché »). Le reste, c'est du bruit.
- Pas de point « · » entre deux mots ; écris une virgule, des parenthèses ou sépare sur deux lignes.
- Boutons : un verbe (« Buquer », « Annuler »), pas « Valider ».

## Toucher et clavier

- Zone cliquable de **44 px** au minimum (48 px pour les gestes d'argent de la caisse). Un petit bouton-icône reçoit la classe `zone-tactile`.
- Le focus au clavier est visible partout (jeton `--mytbk-focus`) : ne mets jamais `outline-none` sans le remplacer.
- Un bouton-icône a un `aria-label`.
- Un résultat qui apparaît (buquage fait, erreur) est annoncé avec `role="status"`.

## Erreurs, annulation, chargement

- Prévoir un retour en arrière : « Annuler » sur une action réversible, une confirmation claire sinon (`wire:confirm` en attendant la boîte maison).
- Un bouton qui enregistre se désactive pendant l'envoi (`wire:loading.attr="disabled"`), surtout pour l'argent.
- Un état vide dit quoi faire ensuite, pas seulement « Aucun… ».
- Message d'erreur : ce qui s'est passé, puis quoi faire.

## Avant de proposer la PR

1. Regarde l'écran à 360 px (téléphone) et à 1280 px.
2. Passe au clavier : Tab, Entrée, Échap.
3. Mets la taille du texte sur « Très grand » : rien ne doit se chevaucher.
4. Les trois thèmes (clair, sombre, système) restent lisibles.

## Texte long

Un nom, une note ou un code trop long doit passer à la ligne, jamais sortir de
l'écran. Le CSS global (`overflow-wrap` et `min-width: 0` sur les `flex-1`) le
fait déjà. Dans une rangée avec plusieurs boutons, ajoute `flex-wrap` et
`break-words` sur le texte.

## Mise en page à plat

Une `flux:card` n'a pas de cadre : le CSS global la remplace par un filet fin
et de l'espace (voir `app.css`, « Mise en page à plat »). Pour qu'un objet
qu'on touche ou qu'on répète garde son cadre (une dépense, un budget), ajoute
`data-cadre` sur la carte. À l'accueil, sur grand écran, l'exance et le mode
service passent dans une colonne à droite.

## Bulle « i »

Pour expliquer ce que fait une fonction sans alourdir l'écran, mets
`<x-info>Deux phrases au plus.</x-info>` à côté du titre : un clic ouvre la
bulle, un clic ailleurs ou Échap la ferme (composant `components/info.blade.php`,
jetons seulement). Une phrase évidente ne mérite ni bulle ni texte.

## Hiérarchie typographique

Un titre doit toujours être plus fort que le texte qu'il annonce. L'échelle est
dans `app.css` (en rem, elle suit le réglage « taille du texte ») : titre de
page 1,75 rem, titre de section 1,25 rem, texte 1 rem. `flux:heading size="xl"`
est le titre de page, tous les autres `flux:heading` sont des titres de section.
Le gras est réservé aux consignes. Un grand espace avant une section, un petit
après. Le repère d'accent (`--mytbk-repere`, 3 px en tête de section) et les
liens d'action (`.lien-action`) sont les seules choses en couleur d'accent : au
plus deux couleurs d'accent par écran, les couleurs d'état (succès, alerte,
danger) gardent leur sens.
