# Copier les données de la prod sur le site de test

Pour faire essayer le site avec tout ce qui a été saisi en prod. **Tout le contenu du site de
test est remplacé.** La prod est seulement lue. Les vraies données restent sur nos serveurs :
rien dans le dépôt ni sur GitHub, et les copies de travail sont effacées à la fin.

Sur pve1, en root, une fois le code à jour sur le test (mise à jour automatique de `dev`) :

```bash
curl -fsSO https://raw.githubusercontent.com/iresamcluny/mytbk-v2/dev/deploiement/mytbk-copier-prod
bash mytbk-copier-prod verifier             # lecture seule : accès, tailles, version
bash mytbk-copier-prod copier --confirmer
```

## Ce qui est fait

1. Les deux bases et les fichiers (`storage/app`) de la prod sont lus. Le `.env` de la prod n'est **pas** copié.
2. Sur le test : mise à jour automatique, tâches planifiées et worker arrêtés, site en maintenance.
3. Sauvegarde du test dans `/var/backups/mytbk-avant-copie/` (bases, fichiers, `.env`), jamais purgée toute seule.
4. `MAIL_MAILER=log` dans le `.env` du test : **plus aucun mail ne part**.
5. Chargement, migrations du test (il peut être en avance sur la prod), puis `mytbk:nettoyer-copie-de-prod` :
   envois en attente, sessions, jetons, appareils abonnés aux notifications et appareils Wi-Fi effacés ;
   PIN serveur effacés ; HelloAsso et QR code en caisse éteints, réglages HelloAsso de la prod effacés.
6. Les réglages HelloAsso et Wi-Fi que le test avait sont remis (le paiement reste éteint).
7. Contrôle des soldes, puis tout est relancé.

## Après la copie

- Les testeurs se connectent avec **leur compte et leur mot de passe de prod**, puis refont leur PIN serveur.
- Les comptes de démo (`@example.test`) et les essais faits sur le test disparaissent. Les PC de caisse
  enregistrés sur le test sont à enregistrer de nouveau.
- « Mot de passe oublié » et le changement d'adresse ne marchent pas sur le test (aucun mail).
- Les mots de passe partagés (Tuysse, Ressources) sont ceux de la prod.
- Ne recrée pas les comptes de démo avec `mytbk:preparer-test` sans changer leur mot de passe :
  le site de test est joignable depuis Internet et contient de vraies données.
- Pour rallumer le rechargement en ligne : saisir des identifiants HelloAsso de **bac à sable**, puis activer.

## Revenir en arrière

Sur le test (VM 124), en root :

```bash
bash /var/www/mytbk/deploiement/mytbk-recevoir-copie restaurer /var/backups/mytbk-avant-copie/<date>
```

Si le chargement échoue, le test reste en maintenance, rien ne part, et le script affiche cette commande.
