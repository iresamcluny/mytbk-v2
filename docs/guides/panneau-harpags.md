# Panneau harpag's : negat'ss et buquer pour un service

Pour les harpag's d'une série (HA pour l'Asso, HMP pour le MP). Tout se fait
en **mode service** : Accueil → « Passer en mode service » → ton rôle de série.

## Mise en place (admin iresam, une fois par série)

1. Créer le rôle de la série en **choisissant l'entité** (Asso ou MP), voir
   [Créer un rôle](creer-un-role.md).
2. Autoriser les permissions « Buquer au nom d'un service » et « Voir et
   exporter les negat'ss », puis les donner au niveau voulu (le chef² le fait).
3. Ouvrir « Buquer pour un service » en mode service avec ce rôle, et, tout en
   bas, **autoriser les services** pour lesquels la série peut buquer
   (C-vis, bb, gala…). Seuls les services de la même entité sont proposés.

## Buquer pour un service

- **Un PG** : choisis le service, cherche le PG, saisis le montant et la
  description (« Pull taille M »). Le PG voit « Harpag's (C-vis) : Pull taille M ».
- **Une liste** : télécharge le modèle CSV (`identifiant;montant;description;motif`).
  L'identifiant est « buque fam's » (exemple : `Machin 92-123`) ou le numéro
  du compte. Dépose le fichier : l'**aperçu** marque chaque ligne OK, en
  avertissement (le compte passera en négatif) ou en erreur. **S'il reste une
  erreur, rien n'est buqué** : corrige le fichier et recommence.
- **Comptes bloqués ou désactivés** : tu peux les buquer (pour récupérer un
  negat'ss, une cotisation) avec un **motif obligatoire**.
- **Se tromper** : « Annuler » sur un buquage, ou « Annuler le lot » pour tout
  un fichier. Le PG est recrédité par une contre-écriture ; rien n'est effacé.

## Negat'ss

La liste des comptes en négatif de ton entité, avec recherche, filtres par
prom's et tabagn's, tri, et **export CSV** (s'ouvre directement dans Excel).
Lecture seule.

## Pour les développeurs

Logique : `app/Domaines/Harpags/` (`BuquagesDeService`, `Negatss`). Écrans :
`app/Livewire/Harpags/`. Tests : `tests/Feature/Harpags/`.
