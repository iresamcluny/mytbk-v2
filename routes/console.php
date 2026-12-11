<?php

use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Tâches planifiées
|--------------------------------------------------------------------------
| Sur le serveur, une seule ligne de cron lance tout :
|   * * * * * cd /chemin/du/site && php artisan schedule:run
| Voir la liste : php artisan schedule:list
*/

// Règle vérifiée en continu : somme des soldes = somme des mouvements (§ 11).
Schedule::command('mytbk:verifier-soldes')->hourly();

// Comptes temporaires arrivés à expiration (§ 2.5).
Schedule::command('mytbk:desactiver-comptes-expires')->dailyAt('03:05');

// Durées de conservation des données personnelles (§ 2.7) : voir PurgeDonnees.
Schedule::command('mytbk:purger-donnees')->dailyAt('03:20');

// « Sans alcool » arrivés à la fin de leur durée (§ 2.6).
Schedule::command('mytbk:lever-sans-alcool-termines')->hourly();
