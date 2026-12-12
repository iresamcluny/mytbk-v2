# Architecture

## La pile

- **Laravel 12** (PHP 8.4) et **MariaDB**.
- **Livewire** pour les pages (un composant PHP + une vue Blade par écran),
  avec les composants d'interface **Flux** (version gratuite) et Tailwind.
- **Alpine.js** (fourni par Livewire) pour le panier de l'écran caisse
  (`resources/js/caisse.js`), **Reverb** viendra pour le temps réel.

Pourquoi ces choix : voir [decisions.md](decisions.md).

## Où est quoi

```
app/
  Domaines/            ← toute la logique métier, un dossier par domaine
    Annuaire/          PG, groupes, états des comptes, import CSV
    Argent/            LE journal comptable (seul endroit où l'argent bouge)
    Caisse/            postes de caisse, PIN serveur, consos, buquage
    Droits/            rôles, niveaux, permissions, mode service
    Historique/        qui a fait quoi, quand
    Migration/         reprise de l'ancienne base buqueurv5 (une seule fois)
    Pians/             bars et services
    Reglages/          réglages modifiables depuis l'admin
    Stock/             articles, réceptions, inventaires, journal du stock
    Alcoolemie/        taux d'alcool estimé à la caisse, poids et sexe facultatifs
  Livewire/<Domaine>/  les écrans (un fichier = une page)
  Http/                middlewares (caisse, mode service…), petits contrôleurs
  Console/Commands/    commandes artisan (mytbk:…)
resources/views/ecrans/<domaine>/   les vues des écrans
routes/web.php         toutes les pages et leurs droits
routes/console.php     les tâches planifiées
config/mytbk.php       réglages métier par défaut (découvert, PIN…)
database/migrations/   le schéma de la base
tests/Feature/<Domaine>/  les tests
```

Règle simple : la **logique** va dans `app/Domaines`, l'**écran** dans
`app/Livewire` et ne fait qu'appeler la logique. Un test vise la logique.

## Deux bases de données

| Connexion | Base | Contenu |
|---|---|---|
| `mariadb` (défaut) | `mytbk` | tout, dont le journal comptable de l'**Asso** (compte 1) |
| `mp` | `mytbk_mp` | uniquement le journal comptable et les soldes du **MP** (compte 2) |

Pourquoi : le détail du compte 2 doit pouvoir être **effacé une fois par
an**, y compris dans les sauvegardes (§ 3.7 de la conception). Une base à
part permet une durée de conservation des sauvegardes différente, et de
l'exclure des copies de staging.

Pour lire le journal d'une entité : `Mouvement::de(Entite::Mp)`.

## Le journal comptable (domaine Argent)

- Chaque mouvement d'argent est **une ligne de `mouvements`**, jamais
  modifiée ni supprimée (le modèle lève une exception si on essaie).
- Le **solde** est la somme des mouvements, gardé en cache dans `soldes`.
  `php artisan mytbk:verifier-soldes` (toutes les heures) vérifie l'égalité.
- Montants en **centimes entiers**. Négatif = débit, positif = crédit.
- **Découvert** : jamais sous −50 € par défaut (réglage par entité).
- **Double envoi** : chaque mouvement porte un `uuid` créé par l'appelant ;
  le même uuid n'est enregistré qu'une fois.
- **Annulation** : contre-écriture, une seule par mouvement (contrainte
  d'unicité sur `annule_mouvement_id`).
- **Entités** : un bar ne débite que son entité ; pas de recharge CB sur MP.
- Le mouvement et le solde changent dans **une seule transaction**, avec un
  verrou sur la ligne du solde.

Qui a le droit de faire quoi (serveur, trésorier, délais d'annulation…) est
vérifié **avant** d'appeler le journal, par l'écran ou le service concerné.

## Les droits

- Un **rôle** (bb, harpag's HA, trésorier Asso, I-Resam…) a des **niveaux**
  (chef², zident, motiv'ss…) qui donnent des **permissions**.
- La liste des permissions est dans le code : `App\Domaines\Droits\Permission`.
  L'admin ne fait que les attribuer.
- Vérifier un droit : `$pg->aLaPermission(Permission::Buquer, $bar)`, ou dans
  une route / une vue : `can:gerer-comptes`, `@can('admin-iresam')`.
- Modifier un rôle : toujours par `GestionRoles`, qui applique les garde-fous
  (un chef² ne donne que ce qu'il a, permissions non délégables, toujours un
  chef², tout est historisé).

## Les caisses

Un PC devient caisse avec un **code à usage unique** donné par un admin
iresam. Le navigateur garde alors un jeton secret dans un cookie ; sans ce
cookie, `/caisse` est inaccessible, même avec un compte PG. Le PIN serveur
identifie ensuite qui sert.

## Buquer (étape 2)

```
navigateur (caisse.js : panier, clavier, PIN)
  → Caisse\Ecran (PC du bar) ou Service\Caisse (mode service)
      hérite de Caisse\EcranDeBuquage : revérifie le PC ou le mode service
  → App\Domaines\Caisse\Buqueur : serveur, client (ZK ?), consos du bar,
      alcool, montant maximum
  → App\Domaines\Argent\Journal : découvert, mode absence, double envoi,
      mouvement + détail (buquage_lignes) dans une transaction
```

- `RechercheClient` : buque, fam's, nom, fautes de frappe, clients récents
  en tête.
- `Suggestions` : « comme d'habitude » et « en ce moment » (chacun se montre ou se cache dans « Mon compte », préférence du PG qui sert en mode service).
- Les réglages de la caisse (montant maximum, délais d'annulation, clients
  récents) sont dans `config/mytbk.php`, section `caisse.*`.

## Le style : jetons et futurs thèmes

Les couleurs, rayons et ombres sont des **jetons** définis une seule fois
dans `resources/css/app.css` (`--mytbk-…`), et utilisés par nom dans les
vues : `bg-surface`, `bg-tuile`, `text-texte-doux`, `text-marque`,
`rounded-tuile`, `shadow-flottant`… Pas de couleur en dur dans une vue
nouvelle. Un thème n'aura qu'à redéfinir ces variables : l'interface change,
le fonctionnement reste le même.

## Environnements

| | Dev | Staging | Prod |
|---|---|---|---|
| Où | ton PC (Sail) | VM pve1 | VM pve1 |
| Données | fausses (`--seed`) | copie anonymisée, **sans le compte 2** | vraies |
| Bandeau « environnement de test » | oui | oui | non |

Le bandeau s'affiche dès que `APP_ENV` n'est pas `production`. Il est
placé hors du bloc du menu (grille Flux) et n'est pas collant : voir
`partials/bandeau-environnement.blade.php`.
