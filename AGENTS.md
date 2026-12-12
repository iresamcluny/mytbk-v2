# Consignes pour les assistants IA (Claude, Cursor, Copilot…) et pour les humains

Ce fichier est lu automatiquement par les outils d'IA. Il s'applique à
**toute** modification du dépôt, même petite, même « rapide ».

Le site est repris chaque année par de nouveaux étudiants. Le code doit
rester **ennuyeux, évident et en français**. Lis `LISEZMOI.md` et
`docs/architecture.md` avant de modifier quoi que ce soit.

## Règles obligatoires

1. **Un test pour chaque modification.** Pas de test, pas de fusion.
   Lance `php artisan test` (ou `./vendor/bin/sail artisan test`) avant de
   proposer une modification : tout doit être vert.
2. **Rien sur l'argent sans test.** Tout mouvement d'argent passe par
   `App\Domaines\Argent\Journal`, et uniquement par lui. On ne modifie, ne
   supprime ni ne « corrige » jamais une ligne de `mouvements` : on fait une
   contre-écriture (`Journal::annuler`). Les montants sont des **centimes
   entiers** (`int`), jamais des `float`.
3. **Les deux entités sont séparées.** Asso (compte 1) et MP (compte 2) ont
   chacune leur base. Un bar ne débite que le compte de son entité. Jamais de
   recharge CB sur le compte 2.
4. **Aucune valeur métier en dur.** Découvert, délais, plafonds, nombre
   d'essais… vont dans `config/mytbk.php` (section `reglages`, avec
   explication, défaut et bornes) et se lisent avec
   `Reglages::valeur('...')`.
5. **Les droits viennent des rôles**, jamais d'une colonne ou d'un `if` sur
   un nom de personne. Vérifier avec `$pg->aLaPermission(Permission::X, $bar)`.
   Modifier un rôle : passer par `GestionRoles`.
6. **Tout ce qui change un compte, un rôle ou un réglage est noté** dans
   l'historique (`Historique::noter(...)`).
7. **Le vocabulaire de l'asso, en français, partout** : `Pg`, `Pians`,
   `Buquage`, `Negatss`, `Harpags`, `Zident`… Voir `docs/glossaire.md`.
   Pas de traduction anglaise des notions métier.
8. **Un dossier par domaine** : `app/Domaines/<Domaine>/` pour la logique,
   `app/Livewire/<Domaine>/` pour les écrans, `resources/views/ecrans/<domaine>/`
   pour leurs vues, `tests/Feature/<Domaine>/` pour les tests.
9. **La doc est à jour dans la même PR** : glossaire si un mot nouveau
   apparaît, `docs/decisions.md` si une décision est prise, un guide si une
   procédure change.
10. **Dépôt public** : aucun secret, aucune vraie donnée (noms, mails,
    soldes, copie de base), jamais, même dans les tests ou l'historique git.
    Les fausses données sont générées (`database/factories`, `database/seeders`).
11. **Une donnée sur une personne = RGPD** : l'ajouter à l'export et à l'anonymisation, et au registre de `docs/rgpd.md`.
12. **Code formaté** : `vendor/bin/pint` avant de committer (la CI vérifie).
13. **Pas de bibliothèque exotique, pas d'astuce.** Ce que Laravel fournit
    d'abord. Ajouter une dépendance = une ligne dans `docs/decisions.md`.
14. **Tout import (CSV ou autre) propose son modèle téléchargeable** sur sa
    page, avec une ligne d'exemple, et un test vérifie que l'aperçu comprend
    ce modèle (voir `ExportsComptaTest`).

15. **La carte du code est à jour** : `CLAUDE.md` (« Carte du code ») doit
    refléter toute modification de structure (domaine, route, permission,
    fichier clé déplacé). Les assistants s'en servent pour ne pas relire tout
    le dépôt.
16. **Aucune couleur en dur dans les écrans** (pas de `text-zinc-500`,
    `bg-red-600`, `dark:…`) : on utilise les jetons de `resources/css/app.css`
    (`text-texte-doux`, `text-danger`, `border-ligne`…), pour que des thèmes
    puissent tout changer plus tard. Un test (`tests/Feature/Style`) le vérifie.
    Règles de lisibilité (textes, contrastes, zones tactiles, focus) :
    `docs/guides/ui-et-accessibilite.md`.

## Commandes utiles

```bash
./vendor/bin/sail up -d                 # démarrer
./vendor/bin/sail artisan test          # tous les tests
./vendor/bin/sail artisan migrate:fresh --seed   # repartir de fausses données
./vendor/bin/sail bin pint              # formater le code
./vendor/bin/sail artisan mytbk:verifier-soldes  # contrôle soldes = mouvements
```
