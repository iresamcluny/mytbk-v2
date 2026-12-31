# Protéger les branches main et dev sur GitHub

À faire une fois par un administrateur du dépôt (§ 10.3). Sans ça, les
garde-fous de la CI et de CODEOWNERS ne sont que des conseils.

GitHub → le dépôt → **Settings → Branches → Add branch ruleset** (ou
« Branch protection rule ») pour `main` (la prod) et pour `dev` (le test) :

- [x] **Require a pull request before merging**
  - [x] Require approvals : 1
  - [x] **Require review from Code Owners** (zone argent sous double validation)
- [x] **Require status checks to pass** : choisir le check `tests`
- [x] **Block force pushes**
- [x] Ne pas autoriser de contournement, même pour les admins

Sur l'offre gratuite de GitHub, ces règles ne s'appliquent qu'aux dépôts
**publics** (d'où le choix d'un dépôt public, décision du 04/12/2026).
