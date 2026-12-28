# MyTBK — tu reprends l'asso, voici ta première journée

MyTBK réunit en **un seul site** ce qui était éclaté entre l'ancien MyTBK et
les trois copies du Buqueur : les comptes des PG, les caisses des bars, les
harpag's, la trésorerie. Chacun y voit ce que ses **rôles** lui permettent.

> Ce dépôt est **public**. Rien de secret ni de réel ne doit y entrer : ni
> mot de passe, ni clé, ni nom ou solde d'un vrai PG.

## 1. Installer le site sur ton PC (une commande)

Il te faut **Docker** :
- Windows : [Docker Desktop](https://www.docker.com/products/docker-desktop/) avec WSL 2,
  puis travaille dans le terminal **Ubuntu** (WSL), pas dans PowerShell ;
- Mac / Linux : Docker Desktop ou Docker Engine.

Puis, dans le dossier du dépôt :

```bash
./installer.sh
```

C'est tout. Le site tourne sur http://localhost avec de **fausses données** :

| Compte | Mot de passe | Ce qu'il voit |
|---|---|---|
| `admin@example.test` | `password` | admin iresam : tout |
| `zident.bb@example.test` | `password` | chef² du bb : gère son rôle |
| `harpags.ha@example.test` | `password` | chef² des harpag's HA |
| `tresorier.asso@example.test` | `password` | trésorier Asso |
| `tresorier.mp@example.test` | `password` | trésorier MP |
| `mp@example.test` | `password` | chef² du service MP |

Les mails que le site envoie (bienvenue, mot de passe oublié) sont
interceptés et visibles sur http://localhost:8025.

Ensuite, au quotidien :

```bash
./vendor/bin/sail up -d          # démarrer
./vendor/bin/sail npm run dev    # l'interface se recharge toute seule quand tu modifies une vue
./vendor/bin/sail artisan test   # lancer les tests
./vendor/bin/sail down           # arrêter
```

## 2. Comprendre en 10 minutes

- **[docs/glossaire.md](docs/glossaire.md)** : pians, buquage, zident, negat'ss, chef²…
- **[docs/architecture.md](docs/architecture.md)** : où est quoi dans le code, et les règles d'argent.
- **[docs/decisions.md](docs/decisions.md)** : pourquoi c'est fait comme ça.
- **[docs/rgpd.md](docs/rgpd.md)** : les données personnelles, leurs durées, et quoi faire quand tu en ajoutes une.
- **[AGENTS.md](AGENTS.md)** : les règles à respecter (lues aussi par les IA).

## 3. Les règles d'or

1. Tout passe par une **pull request** : personne ne pousse sur `main`.
2. Les **tests** doivent passer, sinon pas de fusion.
3. L'argent ne bouge que par **`App\Domaines\Argent\Journal`**, et toute
   modification de cette zone est relue par les responsables (`.github/CODEOWNERS`).
4. Les réglages qui changent chaque année se font **dans l'admin**, pas dans le code.

## 4. Guides pratiques

- [Contribuer (version courte, avec la carte du code pour les IA)](docs/contribuer.md)
- [Ajouter une permission](docs/guides/ajouter-une-permission.md)
- [Créer un rôle et le confier à un chef²](docs/guides/creer-un-role.md)
- [Enregistrer un PC comme caisse](docs/guides/enregistrer-une-caisse.md)
- [Buquer en caisse (pour les serveurs)](docs/guides/buquer-en-caisse.md)
- [Panneau harpag's : negat'ss et buquer pour un service](docs/guides/panneau-harpags.md)
- [Modifier une page](docs/guides/modifier-une-page.md)
- [Protéger la branche main sur GitHub](docs/guides/proteger-main.md)
- [Installer la biaude 3D](docs/guides/installer-la-biaude-3d.md)
- [Migrer l'ancien Buqueur (une seule fois, à la bascule)](docs/guides/migrer-l-ancien-buqueur.md)
- Ouvrir la prod, mettre à jour, sauvegarder et restaurer : [docs/guides/ouvrir-le-site-en-production.md](docs/guides/ouvrir-le-site-en-production.md) (contrôle : `php artisan mytbk:verifier-installation`).
- [Checklist de passation annuelle](docs/passation.md)

## 5. État de la refonte

Le **socle** (étape 1) est en place : comptes PG, groupes, comptes
temporaires et import CSV ; rôles, niveaux et chef² ; mode PG / mode
service ; compte caisse lié au PC et PIN serveur ; journal comptable des
deux entités.

La **caisse** (étape 2) aussi : buquage sur le PC du bar avec le PIN du
serveur, ou en mode service sans PIN ; annulation en 10 s puis encadrée ;
recherche tolérante du client ; tout au clavier ou au doigt. Les étapes
suivantes (harpag's, trésorerie, stock, rechargements…) sont décrites dans
le document de conception de l'I-Resam.
