<?php

namespace App\Providers;

use App\Domaines\Annonces\Annonces;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Boutique\Boutique;
use App\Domaines\Droits\AppartenancesEnMemoire;
use App\Domaines\Droits\GestionRoles;
use App\Domaines\Droits\Permission;
use App\Domaines\Droits\Role;
use App\Domaines\Installation\GardeFouDeProd;
use App\Domaines\Reglages\ReglagesEnMemoire;
use App\Domaines\Sondages\Sondages;
use App\Http\Middleware\ModuleActif;
use App\Http\Middleware\PosteDeCaisse;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // « scoped » : une instance neuve par requête web, par tâche de la file et par test.
        $this->app->scoped(ReglagesEnMemoire::class);
        $this->app->scoped(AppartenancesEnMemoire::class);
    }

    public function boot(): void
    {
        // Hors prod, Eloquent signale un attribut ignoré en silence (faute de
        // frappe dans un nom de colonne) au lieu de le laisser passer.
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());

        if ($proxies = config('mytbk.proxies_de_confiance')) {
            TrustProxies::at($proxies);
        }

        $this->definirLesDroits();

        // Retour de HelloAsso : la limite compte par paiement, pas par adresse IP. Toute l'école sort par la
        // même adresse : un soir de rush, le 31e payeur de la minute lisait « Too Many Requests » après avoir payé.
        RateLimiter::for('retour-de-paiement', fn (Request $requete) => Limit::perMinute(30)->by('retour-de-paiement:'.$requete->path()));

        // Une transaction annulée a pu laisser en mémoire des droits ou des
        // réglages qui ne sont pas en base : on relira.
        Event::listen(TransactionRolledBack::class, function () {
            app(AppartenancesEnMemoire::class)->oublier();
            app(ReglagesEnMemoire::class)->oublier();
        });

        // migrate:fresh et db:wipe ne vident que la base principale : on vide
        // aussi la base du compte 2 (MP), sinon ses tables restent en place.
        // En prod, elles sont refusées avant (la base MP était vidée avant même la question « Êtes-vous sûr ? »).
        Event::listen(CommandStarting::class, function (CommandStarting $event) {
            GardeFouDeProd::verifier($event->command);

            if (in_array($event->command, ['migrate:fresh', 'db:wipe'], true)) {
                Schema::connection('mp')->dropAllTables();
            }
        });

        // Les actions Livewire repassent par ces vérifications de la route de leur page :
        // le PC de la caisse, et le module encore allumé (un module éteint par l'admin
        // coupe aussi les pages déjà ouvertes, pas seulement les nouvelles).
        Livewire::addPersistentMiddleware([PosteDeCaisse::class, ModuleActif::class]);
    }

    /**
     * Droits utilisés dans les routes et les vues (@can, ->can()).
     * La logique est dans Pg::aLaPermission et GestionRoles.
     */
    private function definirLesDroits(): void
    {
        // Un admin iresam a tous les droits.
        Gate::before(fn (Pg $pg) => $pg->estAdminIresam() ? true : null);

        Gate::define('admin-iresam', fn (Pg $pg) => $pg->estAdminIresam());
        Gate::define('gerer-roles', fn (Pg $pg) => $pg->aLaPermission(Permission::GererRoles));
        Gate::define('gerer-bars', fn (Pg $pg) => $pg->aLaPermission(Permission::GererBars));
        Gate::define('gerer-comptes', fn (Pg $pg) => $pg->aLaPermission(Permission::GererComptes));
        Gate::define('imposer-sans-alcool', fn (Pg $pg) => $pg->aLaPermission(Permission::ImposerSansAlcool));
        Gate::define('voir-tuysse', fn (Pg $pg) => $pg->aLaPermission(Permission::VoirTuysse));
        Gate::define('acheter-boutique', fn (Pg $pg) => app(Boutique::class)->droitDAcheter($pg));
        Gate::define('voir-qveur', fn (Pg $pg) => $pg->aLaPermission(Permission::VoirQveur));
        Gate::define('gerer-sondages', fn (Pg $pg) => app(Sondages::class)->peutGererDesSondages($pg));
        Gate::define('gerer-annonces', fn (Pg $pg) => app(Annonces::class)->peutGerer($pg));
        Gate::define('reglages-avances', fn (Pg $pg) => $pg->aLaPermission(Permission::ReglagesAvances));
        Gate::define('gerer-role', fn (Pg $pg, Role $role) => app(GestionRoles::class)->peutGerer($pg, $role));
    }
}
