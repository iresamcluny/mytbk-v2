# Envoyer des mails (configuration du serveur)

## D'où partent les mails

- Le site met les mails dans la file d'attente `database` (notifications : changement d'adresse, alerte d'adresse, réservation d'amphi, négatif…).
- Le worker `mytbk-file.service` les prend et les envoie.
- Les mails de compte (bienvenue, mot de passe oublié, changement d'adresse) refusés par le relais sont réessayés 8 fois en une demi-journée (`MailDeCompte`), puis vont dans `failed_jobs`.
- Sur le test et la prod, l'envoi passe par le relais OVH de l'I-Resam : `smtp.mail.ovh.net`, port 587 (STARTTLS), compte `no-reply@i-resam.net`.
- `MAIL_FROM_ADDRESS` doit être identique à `MAIL_USERNAME` : OVH refuse un autre expéditeur.
- Le mot de passe SMTP n'est **que** dans le `.env` du serveur, jamais dans le dépôt (public). En local, `.env.example` utilise Mailpit (http://localhost:8025).

## Changer la configuration sur un serveur

1. Sauvegarder : `cd /var/www/mytbk && sudo cp .env .env.sauvegarde`.
2. Modifier les lignes `MAIL_*` du `.env`.
3. `sudo -u www-data php artisan config:cache` (le site met la config en cache).
4. `sudo systemctl restart mytbk-file.service` (sinon le worker garde l'ancienne config).

## Vérifier sans envoyer

```bash
cd /var/www/mytbk && sudo -u www-data HOME=/var/lib/mytbk-deploiement php artisan tinker
```

Puis : `Mail::mailer('smtp')->getSymfonyTransport()->start();`
Pas d'erreur = connexion, TLS et identifiants OK.

## Envoyer un mail de test

Dans le même tinker :

```php
Mail::raw('Test mytbk', fn ($m) => $m->to('ADRESSE')->subject('Test SMTP'));
```

## Le piège `MAIL_MAILER=log`

Le mailer `log` écrit les mails au niveau debug. Avec `LOG_LEVEL=info` (le cas du test), ils sont jetés sans trace, alors que les tâches de la file sont bien marquées faites. Sur un serveur, utiliser `MAIL_MAILER=smtp`.

## Un mail ne part pas : où regarder

- `journalctl -u mytbk-file.service` (le worker tourne-t-il, quelles erreurs ?).
- Table `failed_jobs` (`php artisan queue:failed`).
- `storage/logs/laravel-AAAA-MM-JJ.log`.
- Après toute modification du `.env` : `config:cache` puis redémarrage du worker (voir plus haut).
