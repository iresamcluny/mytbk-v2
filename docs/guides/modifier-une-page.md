# Modifier une page

Chaque page = une route dans `routes/web.php` → un composant dans
`app/Livewire/<Domaine>/` → une vue dans `resources/views/ecrans/<domaine>/`.

Exemple, l'accueil d'un PG :
- route `accueil` → `App\Livewire\Mytbk\Accueil`
- vue `resources/views/ecrans/mytbk/accueil.blade.php`

1. `./vendor/bin/sail npm run dev` pour voir les changements en direct.
2. Modifie la **vue** pour l'affichage. Les composants d'interface
   (`<flux:button>`, `<flux:input>`…) sont documentés sur fluxui.dev.
3. Si la page doit faire une **action**, ajoute une méthode publique au
   composant, qui appelle la logique de `app/Domaines` (jamais de règle
   métier dans le composant lui-même).
4. Pour les couleurs, utilise les **jetons de style** (`bg-surface`,
   `text-texte-doux`, `text-marque`…, voir `docs/architecture.md`), jamais
   une couleur en dur : c'est ce qui permettra les thèmes.
5. Ajoute ou adapte le test (`tests/Feature/...`), puis `sail artisan test`.
