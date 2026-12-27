# Ajouter une permission

Exemple : une permission « Voir les fûts ».

1. Dans `app/Domaines/Droits/Permission.php`, ajoute un cas :
   ```php
   case VoirLesFuts = 'voir_les_futs';
   ```
   et son libellé dans `libelle()`. Si un chef² ne doit **pas** pouvoir la
   donner, ajoute-la à la liste de `delegable()`. Range-la aussi dans une
   section de `section()` (l'écran du rôle les affiche par section, avec une
   case « Tout » et un compteur) ; un test échoue si une section manque. Si
   la permission n'a **pas d'outil en mode service** (accès côté PG),
   ajoute-la à `ouvreLeModeService()` : sinon le rôle aura un mode service.
2. Utilise-la là où le droit se vérifie :
   ```php
   abort_unless($pg->aLaPermission(Permission::VoirLesFuts, $bar), 403);
   ```
3. Écris un test qui vérifie qu'un PG **sans** la permission est refusé.
4. PR. Une fois fusionnée, un admin iresam l'autorise pour les rôles voulus
   (page du rôle → « Permissions autorisées »), puis le chef² la donne aux niveaux.
