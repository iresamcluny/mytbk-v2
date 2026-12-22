# Écrire ou refaire un tuto en PDF

Le site propose un **tuto par parcours** (« Servir au bar », « Rentrer du
stock »…) : un PDF d'une ou deux pages, des captures et une phrase par
étape. On le télécharge depuis la bulle « i » d'une page ou depuis le menu
« Tutos » (page Aide).

Personne ne dessine ces PDF à la main. Un script joue le parcours dans un
vrai navigateur, sur le site lancé avec de **fausses données**, prend les
captures, entoure ce qu'il faut toucher et met en page.

| Quoi | Où |
|---|---|
| Les étapes d'un tuto | `docs/tutos/parcours/<cle>.mjs` |
| Le script | `docs/tutos/generer.mjs` |
| La mise en page (couleurs, tailles) | `docs/tutos/gabarit.mjs` |
| Les PDF et leur liste | `resources/tutos/<cle>.pdf`, `resources/tutos/catalogue.json` |
| Le site | `App\Domaines\Aide\Tutos`, `TutoController`, page `aide` |

## Refaire les PDF

Une page a changé : il faut refaire les captures.

```bash
php artisan migrate:fresh --seed
php artisan db:seed --class=TutosSeeder      # ce qu'il faut en plus pour les captures
php artisan serve --port=8000
node docs/tutos/generer.mjs                  # tous les tutos
node docs/tutos/generer.mjs servir-au-bar    # un seul (ou plusieurs clés)
```

Un parcours buque, crée, supprime : repars de `migrate:fresh --seed` (puis
`TutosSeeder`) avant de tout refaire. `TutosSeeder` n'est pas dans les
fausses données ordinaires : il « branche » HelloAsso avec des identifiants
inventés, pour montrer les pages de rechargement. Si une étape ne trouve plus son bouton, le script dit
laquelle et laisse une capture de la page dans `/tmp`. Les PDF refaits se
committent avec le reste.

## Écrire un tuto

Copie `docs/tutos/parcours/servir-au-bar.mjs` et change-le. La clé est le
nom du fichier.

```js
export default {
    cle: 'rentrer-du-stock',
    titre: 'Rentrer du stock',              // un verbe : ce qu'on veut faire
    resume: 'Ajouter une livraison au stock du bar.',
    famille: 'bar',                          // pg, bar, tresorerie ou gestion
    droits: ['gerer_stock'],                 // qui voit ce tuto : permissions (une suffit), ou 'chef' ; rien pour la famille pg
    ordre: 30,                               // place dans sa famille (page Aide)
    pour: 'ceux qui gèrent le stock',
    chemin: 'mode service › Stock › Réception',
    ilFaut: 'le bon de livraison',           // facultatif
    compte: 'zident.bb@example.test',        // compte de démo (mot de passe « password »)
    role: 'bb',                              // rôle du mode service ; rien = mode PG
    ecran: 'telephone',                      // ou 'pc' (le PC du bar, une page large)
    etapes: [
        {
            titre: 'Ouvre la réception',
            texte: 'Dans **Stock**, touche **Réception**.',
            astuce: 'Facultatif : une précision en petit.',
            aller: '/service/stock',                     // ouvrir cette page (facultatif)
            faire: async (page, { toucher }) => { /* gestes avant la capture */ },
            montrer: '[data-test=onglet-reception]',     // entouré ; plusieurs = numérotés
            hauteur: 430,                                // ne garder qu'une bande de l'écran
        },
    ],
    details: [                               // « Les petits plus », en plus petit sous les étapes
        { titre: 'Le détail du panier', texte: 'Chaque ligne a son **−** et son **+**.', faire: async (page) => {}, montrer: '…', cadrer: '…' },
        { titre: 'Sans capture', texte: 'Un petit plus sans geste ni cible est une simple phrase.' },
    ],
    aRetenir: ['Deux ou trois phrases à garder en tête.'],
    siCaCoince: ['Le problème courant : sa solution.'],
};
```

Pour une étape :

- `aller` ouvre une adresse, `faire` fait des gestes (API de Playwright :
  `page.locator(…).click()`, `.fill()`…). Les aides `toucher(page, sélecteur)`
  et `trouver` prennent l'élément **vraiment visible** : une page a souvent
  une copie cachée du même bouton pour l'autre taille d'écran.
  `ouvrirLeMenu(page)` ouvre le menu du téléphone.
- `montrer` entoure un élément (un sélecteur, ou une liste : ils sont alors
  numérotés 1, 2, 3, à reprendre dans le texte). Préfère les `data-test`
  des vues.
- `hauteur` garde une bande de l'écran autour de ce qui est entouré ;
  `cadrer: 'sélecteur'` ne garde qu'un bloc ; `taille: 'demi'` ou `'large'`
  change la largeur de l'étape dans la feuille ; `sansImage: true` pour une
  étape sans capture.
- Les étapes se suivent dans la même page du navigateur : l'étape 4 part de
  l'écran laissé par l'étape 3. Les petits plus (`details`) sont joués après
  la dernière étape, avec les mêmes clés ; `taille: 'large'` leur donne deux
  colonnes sur quatre.
- Quelqu'un d'autre doit avoir agi avant (un PG a contesté, un bar a envoyé
  une liste) : `docs/tutos/preparer.mjs` ouvre une deuxième fenêtre avec un
  autre compte de démo (`enTantQue`) et fait le geste par l'interface.
- Un fichier à envoyer (CSV, image, PDF) : dans `docs/tutos/fichiers/`, avec
  des données inventées.

## Les règles d'un bon tuto

Le lecteur a le PDF sur son téléphone, derrière un bar, et n'a jamais vu
la page.

1. **Un tuto = un geste** qu'on veut faire, nommé par un verbe. Deux gestes,
   deux tutos.
2. **Quatre à huit étapes, une page si possible.** Sur téléphone, trois
   étapes par rangée : avec `hauteur: 430` deux rangées tiennent sur la
   première page.
3. **Une étape = une action et sa capture.** Titre de deux à quatre mots à
   l'impératif, puis une ou deux phrases courtes. On tutoie.
4. **Le nom d'un bouton s'écrit comme à l'écran, en gras** (`**Buquer**`),
   et il est entouré sur la capture.
5. **Les mots de l'asso** (buquer, fam's, negat'ss, zident : voir
   `docs/glossaire.md`), pas de jargon du code, pas de nom de permission.
6. **L'essentiel d'abord, les détails en petit.** Les étapes ne montrent que
   le chemin le plus court. Ce qui est utile mais secondaire (ouvrir le
   panier pour changer une quantité, un raccourci, un filtre) va dans « Les
   petits plus » : deux à quatre, pas plus.
7. **La capture montre un cas simple qui réussit.** Les cas tordus vont dans
   « Si ça coince », en une ligne chacun.
8. **Que de fausses données** : uniquement les comptes des seeders. Jamais
   une capture du vrai site (règle n° 10 d'AGENTS.md).
9. On **relit le PDF** après l'avoir refait : la bonne zone est entourée, rien
   d'important n'est coupé, aucun message d'erreur ne traîne.

## Brancher un tuto sur une page

À côté du titre de la page :

```blade
<flux:heading size="xl">Stock <x-info tuto="rentrer-du-stock" /></flux:heading>
```

La bulle affiche le résumé du tuto et le lien vers le PDF. Avec du texte
(`<x-info tuto="…">Explication.</x-info>`), elle garde l'explication et
ajoute le lien. Un test (`tests/Feature/Aide/TutosTest.php`) refuse une clé
qui n'est pas au catalogue et un tuto du catalogue sans PDF.
