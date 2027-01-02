<?php

use App\Domaines\Installation\VerificationInstallation;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Tâches planifiées
|--------------------------------------------------------------------------
| Sur le serveur, une seule ligne de cron lance tout :
|   * * * * * cd /chemin/du/site && php artisan schedule:run
| Voir la liste : php artisan schedule:list
*/

// Battement du cron : « mytbk:verifier-installation » lit cette heure pour dire si le cron tourne encore.
// Aussi pendant la maintenance : la mise à jour lance ce contrôle juste après, le cron ne doit pas y paraître arrêté.
Schedule::call(fn () => Cache::forever(VerificationInstallation::BATTEMENT_CRON, now()->timestamp))
    ->everyMinute()->name('mytbk-battement-du-cron')->evenInMaintenanceMode();

// Règle vérifiée en continu : somme des soldes = somme des mouvements (§ 11).
Schedule::command('mytbk:verifier-soldes')->hourly();

// Comptes temporaires (§ 2.5) : « expire le 15 » se ferme le 16 vers 4 h (heure de l'école), après la soirée.
Schedule::command('mytbk:desactiver-comptes-expires')->dailyAt('03:05');

// Durées de conservation des données personnelles (§ 2.7) : voir PurgeDonnees.
Schedule::command('mytbk:purger-donnees')->dailyAt('03:20');

// Envois ratés de la file (mail refusé, push perdu) : un mois pour comprendre, puis effacés. Chaque ligne garde
// le message et l'erreur en entier ; une panne du serveur de mails en laisse des milliers.
Schedule::command('queue:prune-failed --hours=720')->dailyAt('03:35');

// Niveaux de rôle à durée limitée : les membres sortent du rôle le lendemain de la date, comme les comptes
// temporaires. Les rappels aux chef² partent le matin, pas au milieu de la nuit.
Schedule::command('mytbk:expirer-niveaux')->dailyAt('03:10');
Schedule::command('mytbk:rappeler-niveaux')->dailyAt('08:00');

// « Sans alcool » arrivés à la fin de leur durée (§ 2.6).
Schedule::command('mytbk:lever-sans-alcool-termines')->hourly();

// Le négatif est limité à une soirée (§ 3.3) : à l'heure de coupure (réglage, 3 h par défaut)
// les comptes encore négatifs passent ZK ; ils sont levés dès que leurs soldes redeviennent positifs.
Schedule::command('mytbk:bloquer-negatss')->hourly();
Schedule::command('mytbk:lever-blocages-negatss')->everyFiveMinutes();

// withoutOverlapping(minutes) : sans durée, une tâche tuée en route (redémarrage du serveur) laisserait son
// verrou 24 h, et la tâche ne tournerait plus de la journée.

// Rechargement en ligne (HelloAsso) : relit les paiements en attente (une notification a pu se perdre)
// et marque « abandonnés » ceux qui ont passé le délai (réglage rechargement.en_ligne_expiration_minutes).
Schedule::command('mytbk:verifier-paiements-helloasso')->everyFiveMinutes()->withoutOverlapping(15);

// Rappel par mail aux PG encore en négatif, avant l'heure de blocage (réglages argent.rappel_negatss_actif
// et argent.heure_rappel_negatss, minuit par défaut) ; l'alerte est aussi sur l'accueil.
Schedule::command('mytbk:prevenir-negatss')->hourly();

// Sondages (§ 7.5) : rappel aux non-votants 24 h avant la clôture, puis annonce du blocage
// de la conso pour un sondage obligatoire clos. Chaque message part une seule fois.
Schedule::command('mytbk:rappeler-sondages')->everyFifteenMinutes()->withoutOverlapping(30);

// Annonces planifiées : la notification part quand elles arrivent en ligne, une seule fois.
Schedule::command('mytbk:notifier-annonces')->everyFiveMinutes()->withoutOverlapping(30);

// Mails attendus tout de suite (mot de passe oublié) : le worker les prend en premier ; ce passage chaque minute
// est le filet si son service n'a pas encore « --queue=prioritaire,default » (deploiement/mytbk-file.service).
Schedule::command('queue:work --queue=prioritaire --stop-when-empty --tries=3 --timeout=60 --max-time=50')
    ->everyMinute()->withoutOverlapping(5)->runInBackground();
