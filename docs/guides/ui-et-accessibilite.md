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

- Le résultat d'une action (« C'est fait », un refus) : `session()->flash('message', …)` ou
  `'erreur'` dans le composant, et `<x-message-action />` une fois en haut de sa vue. Il reste
  collé en haut de l'écran sur une longue page. Un refus gardé dans une propriété du composant
  s'affiche pareil : `<x-message-action :$erreur />`. Un test signale un écran qui l'oublie.
- **Un formulaire ouvert depuis une liste** peut arriver hors de l'écran : on croit que le bouton
  n'a rien fait. Le composant fait `$this->dispatch('montrer', cible: 'id-du-formulaire')`
  (`resources/js/montrer.js`).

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

Pas de largeur fixe pour un champ (`w-72`) : `w-full max-w-72`, pour qu'il
tienne sur un écran de 320 px. Une rangée de l'en-tête de la caisse (bar, client,
recherche) porte `flex-wrap` et une `basis-…` : avec une grande police, la
recherche passe sur sa ligne au lieu de s'écraser. Les media queries (`lg:`)
ne suivent pas la taille du texte : à 125 %, un écran de 1024 px est plus serré
qu'à 100 % ; vérifie les écrans à deux colonnes dans les deux cas.

## Rien ne dépasse de l'écran

Une page ne se fait **jamais** défiler de côté, même sur un téléphone de 320 px
en « Très grand » texte. Ce n'est pas à corriger écran par écran : les causes
sont retirées une fois pour toutes dans `resources/css/app.css` (section
« Rien ne dépasse de l'écran »).

- Un bouton Flux passe son texte à la ligne et ne dépasse jamais sa rangée.
- Les blocs (`div`, `dd`, `li`…) et les champs peuvent rétrécir (`min-width: 0`).
- Un mot trop long (adresse mail) se coupe.
- Des onglets (`flux:navbar`) défilent de côté sans barre ; des boutons
  segmentés se partagent la largeur.

Ce qu'il reste à faire dans un écran :

- une rangée de plusieurs boutons ou badges : `flex flex-wrap gap-2` ;
- pas de largeur minimale plus grande qu'un petit téléphone : `min-w-56` et plus
  s'écrit `min-w-[min(14rem,100%)]` (un test l'impose) ;
- une rangée qui doit vraiment défiler de côté (onglets de la caisse) :
  `sans-barre overflow-x-auto`, pour ne pas montrer la barre grise du navigateur,
  qui ressemble à un chargement.

**Le contrôle automatique.** `tests/navigateur/debordements.mjs` ouvre toutes
les pages dans un vrai navigateur (Playwright), en 360 px et 320 px, dans les
trois tailles de texte, avec chaque compte de démo, en mode PG puis dans chacun
de ses rôles. Il lit la liste des pages dans les routes : une nouvelle page est
contrôlée d'office. La CI le lance à chaque PR (tâche « debordements ») et
refuse la PR si quelque chose dépasse ; le message donne la page, la taille et
l'élément fautif. On corrige la page, on n'ajoute pas d'exception.

Le lancer chez soi : `php artisan migrate:fresh --seed`, `php artisan serve`,
`npx playwright install chromium` (une fois), puis
`node tests/navigateur/debordements.mjs`. Une page qu'aucun compte de démo ne
peut ouvrir est listée « non contrôlée » : lui donner un compte dans les seeders.

## Tableaux sur téléphone et chargement

Un tableau de plus de trois colonnes se lit mal sur 412 px. Ajoute `data-cartes`
à `<flux:table>` (`data-cartes="carte"` s'il est dans une `flux:card p-0!`) et un
`data-label="Nom de la colonne"` sur chaque cellule : sous 640 px, chaque ligne
devient une carte (la première cellule en titre, une cellule sans `data-label`
= les actions, rangées à droite). Sur grand écran rien ne change. Un test
(`TableauxEnCartesTest`) vérifie les libellés.

Quand une liste se recharge après un filtre, mets `<x-squelette wire:loading.flex
wire:target="…" />` avant elle et enveloppe la liste dans
`<div wire:loading.remove wire:target="…">`. La brillance est une animation :
« Réduire les animations » la retire.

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
jetons seulement). La bulle passe devant tout le reste de la page (attribut
`popover` du navigateur, classe `.bulle-info` d'`app.css`) : inutile de lui
chercher un `z-index`. Une phrase évidente ne mérite ni bulle ni texte.

## Valeur à copier

Un mot de passe partagé ou un identifiant qu'on recopie ailleurs s'affiche avec
`<x-a-copier libelle="Mot de passe" :valeur="$motDePasse" test="…" />` : toute
la ligne se touche, « Copié » s'affiche (et se lit). Rien ne s'affiche si la
valeur est vide. Place la ligne avant le lien à ouvrir : on copie, on ouvre, on
colle. La copie demande une page en HTTPS (ou `localhost`).

## Hiérarchie typographique

Un titre doit toujours être plus fort que le texte qu'il annonce. L'échelle est
dans `app.css` (en rem, elle suit le réglage « taille du texte ») : titre de
page 1,75 rem, titre de section 1,25 rem, texte 1 rem. `flux:heading size="xl"`
est le titre de page, tous les autres `flux:heading` sont des titres de section.
Le gras est réservé aux consignes. Un grand espace avant une section, un petit
après. L'accent est le **violet I-Resam** (`--mytbk-repere`, celui de la barre
oblique du logo) : repère de 3 px en tête de section, bouton principal, cases et
interrupteurs, icône du lien courant du menu. Les grands liens d'action
(`.lien-action`) ont un cadre en **dégradé I-Resam** (`--mytbk-degrade`, la ligne
de l'ancien site), qui sert aussi de barre de chargement. Le lien principal d'un écran (« Ouvrir la caisse ») ajoute `.lien-action-principal` : dégradé plein, comme un bouton. Les écrans d'outils (mode service) utilisent `<x-lien-outil>`, qui fait tout cela. Les boutons pleins de taille normale (pas `h-6` ni `h-8`) ont un dégradé plus soutenu, `--mytbk-degrade-bouton`, qui garde un contraste AA avec leur texte (un test le vérifie) ; les barres de résultat d'un sondage utilisent `.barre-degrade`. Les couleurs d'état
(succès, alerte, danger) gardent leur sens. La caisse garde ses propres couleurs
(`bg-marque`).

## Feuille posée

Sur PC, le menu est sur un socle gris (`--mytbk-socle`) et la page est une
feuille blanche posée dessus (filet fin, petite ombre `--mytbk-ombre-feuille`) :
c'est automatique pour toute page du layout `app` (classe `socle` sur `body`).
L'ombre est réservée à ce qui est au-dessus de la page : la feuille, le lien
courant du menu, un menu déroulant, une fenêtre. Sur téléphone, pas de feuille :
la page prend tout l'écran.

## Mouvement : savoir qu'on a cliqué

Chaque geste répond en moins de 100 ms, à l'endroit touché. Rien ne dure plus
de 300 ms. Les règles sont dans `app.css` (« Mouvement ») :

- **Appui** : un bouton Flux, un lien du menu, un `.lien-action` ou tout élément
  de classe `.appui` s'enfonce au contact (80 ms) et revient avec un léger rebond
  (220 ms, `--ease-rebond`). Rien à écrire dans l'écran.
- **Menu** : le lien touché devient courant tout de suite (`app.js`), sans
  attendre la page ; la barre en dégradé montre le chargement.
- **Arrivée d'une page** : ses six premiers blocs montent l'un après l'autre
  (40 ms d'écart). Pas sur la caisse plein écran.
- **Section repliable** : `<div class="repli" data-ouvert><div>…</div></div>`,
  la hauteur s'anime depuis le titre ; le titre dit ce que la section contient.
  Dans une page, utilise `<x-repli cle="…" titre="…" ferme>` dans un parent
  `x-data="repliables"` (`resources/js/repli.js`) : le titre est un bouton, le
  contenu replié est inerte, « Tout replier » et la recherche (`q`,
  `correspond()`) viennent avec. Ne replie que ce qui sert rarement (groupes,
  paliers, masquées) : la liste qu'on vient consulter reste ouverte.
- **Caisse et micromarché** : une ligne qui arrive monte en 220 ms
  (`.ligne-arrive`), un nombre qui change gonfle 200 ms (`.gonfle`, rejoué en
  Alpine par `rejouer($el, 'gonfle')`, en Livewire par un `wire:key` qui change),
  la validation dessine sa coche (`.coche`). Tout est en `animation` : « Réduire
  les animations » les retire.
- **Mot de passe** : tout `flux:input type="password"` porte `viewable` (l'œil) ;
  un test le vérifie. Les PIN n'en ont pas.
- **Coche verte après « Enregistrer »** : entoure le bouton de
  `<x-sauvegarde>` et ajoute `x-on:click="demander()"` au bouton ; côté
  serveur, `$this->dispatch('enregistre')` quand l'enregistrement a réussi (rien
  si l'erreur est refusée). Une fois le chargement fini, la coche se dessine à la
  place du bouton pendant 1,8 s, puis le bouton revient. Pour un réglage dont le
  bouton disparaît une fois enregistré : garde le `@if` à l'intérieur du
  composant et envoie `dispatch('enregistre', cle: $cle)` avec `:cle="$cle"`.
  Inutile si le formulaire se ferme après l'enregistrement.
- **Chargement** : un bouton qui envoie se grise et ne se clique plus (voir
  « Erreurs, annulation, chargement »).
- **Réduire les animations** : réglage du téléphone, ou « Animations : Réduites »
  dans Apparence (`html[data-mouvement]`). Les fondus restent, les mouvements
  partent : n'écris jamais d'animation qui échappe à cette règle.

## Thèmes (Apparence > Thème)

- Un thème ne change que des **jetons** `--mytbk-*` : l'interface fonctionne pareil. Le PG le choisit dans Mon compte > Apparence ; le choix reste dans le navigateur (`localStorage mytbk.theme`), comme la taille du texte, et `partials/head.blade.php` pose `html[data-theme]` avant l'affichage et après chaque `wire:navigate`. Jamais sur l'écran caisse (toujours sombre).
- **Noël** = `resources/css/theme-noel.css` (importé par `app.css`) : sapin / baie / or, crème en clair, vert nuit en sombre ; accent sapin en clair, or doux en sombre. Un nouveau thème = un nouveau fichier de ce genre, une option dans Apparence, une ligne dans `head.blade.php`.
- **Contrastes** : texte, texte doux, accent et texte des boutons en dégradé doivent rester AA (4,5) en clair et en sombre. `tests/Feature/Style/ThemeNoelTest.php` calcule les rapports depuis le CSS : un nouveau thème copie ce test.
- **Décor** : seulement sur les pages de PG (`body.socle`), ni sur les pages pleines (`.page-pleine`), ni en mode service (`body[data-service]`), ni sur la caisse. Il y a :
  - en CSS seul : la guirlande en festons (`html::before`, halo qui respire dans `html::after`), l'étoile du logo, la neige derrière la feuille (PC), le bonnet posé sur le coin de l'avatar et des boutons principaux (boutons pleins en dégradé) ;
  - en SVG maison (`resources/views/components/decor-noel/`, couleurs = jetons) : le traîneau et ses rennes (`<x-decor-noel.attelage>`, sur le bord haut de la feuille sur PC, sur le filet de l'en-tête sur téléphone) et le paysage enneigé au pied de la page (`<x-decor-noel.paysage>` : collines, sapins, bonhomme de neige ; la page lui garde sa place sous le contenu).
- **Règles du décor** : il ne reçoit aucun clic (`pointer-events: none`), ne passe sur aucun texte (le traîneau glisse derrière les boutons de l'en-tête, le paysage a sa place réservée en bas de page), est ignoré des lecteurs d'écran (`aria-hidden`), et ne bouge qu'en `transform` ou en `opacity` (fluide sur téléphone, un test le vérifie). Le traîneau passe toutes les 48 s, calé sur l'heure (`--noel-depart`, posé par `head.blade.php`) : changer de page ne le relance pas.
- **Animations réduites** (appareil ou Apparence) : plus de neige ni de halo, le traîneau reste posé au bout de la ligne sur PC et disparaît de l'en-tête du téléphone.

## Listes de personnes (annuaire)

- **Colonne « matricule »** à gauche (`.annuaire-matricule` dans `app.css`) : la fam's en gros, dans la couleur de repère, et le tabagn's + la prom's dessous, en chiffres alignés. On retrouve quelqu'un d'un coup d'œil, comme on le cherche (par fam's).
- **Grade en pastille** (`.annuaire-grade`) ; le chef² en pastille pleine d'accent (`data-chef`).
- **Rôle déplié : on sait toujours où on est** (`ecrans/annuaire/_role.blade.php`, classes `.annuaire-role*`, `.annuaire-membres`, `.annuaire-groupe`). L'en-tête du rôle ouvert prend la couleur de repère et reste collé en haut de l'écran tant qu'on fait défiler ses membres ; les membres sont en retrait le long d'un filet ; ils sont rangés en groupes titrés (`Repertoire::groupes` : un titre par grade, ou par prom's si on trie par prom's), au lieu d'une pastille répétée sur chaque ligne. Un bouton « Tout replier » apparaît dès qu'un rôle est ouvert.
- **Appeler** : un bouton rond de 44 px (`.annuaire-appel`) avec `aria-label`, le numéro reste écrit en clair dessous le nom.
- **Ce que la recherche a trouvé est surligné** : `<x-surligne :texte :recherche>` (même règle que la recherche, sans accent ni majuscule ; le texte est échappé).
- Pendant la recherche, la liste reste à l'écran, juste estompée (`wire:loading.class="opacity-60"`) : rien ne saute sous le doigt.

**Nom d'un PG** : `{{ $pg->nomEnHtml() }}`, ou `{{ Fams156::phrase('par '.$pg->nomAffiche()) }}`
dans une phrase : la fam's 156 y prend sa police. `nomAffiche()` est le texte simple,
pour un attribut (`aria-label`, `wire:confirm`) ou un export.

## Images en carrousel (annonces)

`<x-carrousel :images="[['url', 'alt', 'largeur', 'hauteur']]" />` : une image à la fois (scroll-snap, on glisse du doigt ; flèches de 44 px, points, flèches du clavier). Pas de défilement automatique, pas de commandes s'il n'y a qu'une image. Les images sont affichées en entier (`object-fit: contain`), avec leur texte alternatif. Les annonces s'affichent avec `<x-annonce>` (titre, badge « Importante » avec icône et mot, carrousel, texte).

## Listes déroulantes

Jamais de `<select>` écrit à la main dans un écran (un test l'interdit) : on écrit
`<flux:select>` avec ses `<flux:select.option>`, comme avant. Le site remplace alors
le menu natif du navigateur (gris, surlignage bleu, différent sur chaque appareil) par
une liste à son style : même cadre que les champs, ligne choisie cochée, couleurs en
jetons (les thèmes s'appliquent tout seuls).

- Vue : `resources/views/flux/select/variants/default.blade.php` ; script :
  `resources/js/liste.js` ; styles : `app.css`, « Listes déroulantes ».
- Le vrai `<select>` reste dans la page, caché : `wire:model`, `wire:change`,
  `data-test` et `:disabled` s'écrivent comme d'habitude sur `<flux:select>`.
  `class` (une largeur, par exemple `max-w-48`) s'applique au conteneur.
- Clavier comme une liste native : flèches, Début/Fin, Entrée ou Espace, Échap, une
  lettre pour sauter à une ligne. Au doigt : lignes de 44 px.
- La liste s'ouvre sous le champ, ou au-dessus s'il n'y a pas la place, et n'est
  jamais coupée par un tableau qui défile.

## Appli installée (Android, iPhone, Windows)

MyTBK s'installe comme une appli (`public/manifest.json`, `public/sw.js`, `resources/js/appli.js`, décision dans `docs/decisions.md`). Ce que ça change pour un écran :

- **Pas de barre du navigateur** : ni bouton retour, ni « actualiser ». Toute page garde son `<x-bouton-retour />`, et « tirer pour actualiser » est refait en JS sur toutes les pages. Une page où recharger ferait perdre une saisie en cours (comme la caisse) pose `data-sans-rafraichir` sur un élément.
- **Rien n'est mis en cache** : pas besoin de penser au hors ligne, la page « Pas de réseau » s'affiche seule.
- Encart d'installation : `<x-installer-appli />` (Mon compte).
- Tuto en images : page `aide/installer`, ouverte par l'icône de téléchargement de l'en-tête (téléphone, mode PG, cachée une fois dans l'appli). Nouvelle capture = la recadrer dans `public/images/installer/`, **sans nom, solde ni contact** (dépôt public).
