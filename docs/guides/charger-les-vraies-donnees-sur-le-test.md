# Charger les vraies données sur le site de test

Le site de test peut recevoir les **vraies données** de l'ancien Buqueur (choix d'Adrien :
elles restent sur son serveur). Les testeurs essaient alors tout le site avec de vrais
comptes, sans mot de passe réel : ils se connectent avec des **comptes de démo**.

> Les vraies données ne vont **jamais** dans le dépôt ni sur GitHub. Ne donne **pas** de CSV
> avec de vrais mails au test : le site envoie de vrais mails (relais OVH, voir
> [envoyer-des-mails.md](envoyer-des-mails.md)). Les comptes de démo ont des adresses `@example.test`.

À faire à la main sur la VM, une fois (le script de déploiement ne touche jamais aux données) :

```bash
cd /var/www/mytbk
# 1. Vider le test (efface les fausses données) : migrations seulement, PAS de seed
sudo -u www-data php artisan migrate:fresh --force
# 2. Charger le dump dans la base buqueurv5 (voir migrer-l-ancien-buqueur.md, § 1)
# 3. Essai à blanc, puis vraie reprise (sans --csv : pas de vrais mails)
sudo -u www-data php artisan mytbk:migrer-buqueur --annuaire=boquettes-data.php --foys=foys
sudo -u www-data php artisan mytbk:migrer-buqueur --annuaire=boquettes-data.php --foys=foys --confirmer
sudo -u www-data php artisan mytbk:verifier-soldes
# 4. Comptes de démo et rôles des bars
sudo -u www-data php artisan mytbk:preparer-test \
  --harpags-asso="Buque fam's" --harpags-asso="Buque" --harpags-mp="Buque fam's"
```

`mytbk:preparer-test` (refuse de tourner en prod, peut être relancée) crée, avec le mot de
passe commun `password` : `admin@example.test` (admin iresam), `pg@example.test` (PG simple,
20 € Asso), un chef² de démo par bar (`<slug du bar>@example.test`, avec caisse), et les
rôles Harpag's et Trésorier des deux entités (`harpags`, `tresorier`, `harpags.mp`,
`tresorier.mp`). Elle affiche la liste.

Elle donne aussi les droits aux rôles repris de l'annuaire (`--annuaire`), selon le grade :
le tableau est dans `app/Domaines/Migration/RolesDeDepart.php`. Un rôle qui a déjà des droits
n'est pas touché. Les harpag'ss et trésoriers donnés par `--harpags-…` (buque, et fam's s'il
y a plusieurs PG) sont ajoutés à ces rôles ; une personne introuvable est signalée.

À la fin de l'essai : `php artisan mytbk:preparer-test --retirer` archive les comptes de démo
et les sort de leurs rôles (`admin@example.test` reste).

Ensuite : supprimer le dump, `boquettes-data.php` et les copies de travail de la VM, et
remettre à la main les réglages du test (HelloAsso, etc.) dans `admin/reglages`.
Les testeurs prennent le compte de démo qui correspond à ce qu'ils veulent essayer.
Pour repartir de fausses données : `migrate:fresh --seed --force`.
