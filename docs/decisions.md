# Journal des décisions

« On a fait X parce que Y. » Ajoute une entrée à chaque décision qui
engage la suite. Les décisions de conception (29/11 au 08/12/2026) sont
dans le document de conception de l'I-Resam ; celles-ci concernent le code.

## 08/12/2026 — Socle

- **Laravel + MariaDB + Livewire** (validé le 02/12/2026) : PHP connu,
  hébergement simple, conventions fortes qui rangent le code au bon endroit,
  et l'IA connaît le cadre par cœur.
- **Point de départ : le « starter kit » Livewire officiel de Laravel**
  (connexion, mot de passe oublié, réglages), avec les composants Flux
  gratuits. L'inscription libre et la suppression de compte sont retirées :
  les comptes sont créés par les admins iresam, et on ne supprime jamais un
  compte qui a de l'historique.
- **Un seul type de compte : le PG.** Les anciens comptes « pian's » (table
  `users`) deviennent des rôles. Le modèle de connexion s'appelle `Pg`.
- **Code en français, rangé par domaine** dans `app/Domaines/<Domaine>`
  (§ 10.1), plutôt que dans `app/Models` comme par défaut dans Laravel.
- **Base séparée pour le compte 2 (MP)** (connexion `mp`), pour que la
  purge annuelle s'applique aussi aux sauvegardes (§ 3.7). Les deux journaux
  ont exactement le même schéma (`SchemaJournal`).
- **Permissions définies dans le code** (enum `Permission`), attribuées aux
  niveaux de rôle dans la base. Ajouter une permission demande donc une PR,
  ce qui est voulu : c'est le code qui la vérifie.
- **Compte caisse = jeton machine** dans un cookie, obtenu avec un code à
  usage unique. Pas de mot de passe de caisse : il ne pourrait que circuler.
- **PIN serveur : HMAC-SHA256** avec une clé hors base (`MYTBK_PIN_CLE`),
  6 chiffres générés par le système.
- **Les tests tournent sur MariaDB**, pas sur SQLite : mêmes verrous et mêmes
  contraintes que la prod, pour les règles d'argent.
- **Mail de bienvenue = lien pour choisir son mot de passe** (24 h), plutôt
  qu'un mot de passe envoyé en clair.

## 08/12/2026 — Migration de l'ancienne base (buqueurv5)

Validé avec Adrien le 08/12/2026. Commande : `mytbk:migrer-buqueur`
(guide : [migrer l'ancien Buqueur](guides/migrer-l-ancien-buqueur.md)).

- **Les soldes sont repris, pas l'historique.** Une ligne « report à
  nouveau » par compte non nul. L'historique des buquages de l'ancienne base
  ne correspond pas aux soldes pour environ la moitié des PG (annulations
  qui effaçaient des lignes, pian's supprimés…) : le rejouer créerait de faux
  écarts. L'ancienne base est archivée hors du dépôt.
- **Arrondi au centime le plus proche.** L'ancienne base stockait les soldes
  en `float`, parfois avec des fractions de centime.
- **Un solde sous le découvert est repris tel quel** (`autoriserSousLeDecouvert`).
  C'est une dette réelle : la refuser ferait disparaître de l'argent. C'est
  la deuxième exception au découvert, après la contestation bancaire.
- **Prénom, nom et mail deviennent facultatifs.** L'ancienne base n'a que
  buque, fam's, tabagn's et promo, qui servent d'identité dans l'asso. Un
  CSV de complément (prénom, nom, mail) les complète ; un PG sans mail ne
  peut pas se connecter tant qu'un admin ne l'a pas ajouté.
- **ZK (compte 1 ou 2) ou débits interdits → compte bloqué**, avec le motif.
  Le blocage est maintenant global au PG, plus par compte.
- **`droit_qveur` = 0 → sans alcool.** `droit_tuysse` n'est pas repris : il
  deviendra un rôle tuysse si besoin.
- **Les anciens comptes pian's deviennent des pian's** dans l'entité de leur
  `harpagserie`. Les rôles et leurs membres se créent à la main.
- **Pas repris** : mots de passe (en partie stockés en clair dans
  l'ancienne base), sexe, poids, photos, annuaire des boquettes, alertes
  financières, stocks de fûts.
