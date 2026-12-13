<?php

namespace App\Providers;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Droits\GestionRoles;
use App\Domaines\Droits\Permission;
use App\Domaines\Droits\Role;
use App\Domaines\Rechargement\PaiementEnLigne;
use App\Domaines\Rechargement\PaiementEnLigneNonConfigure;
use App\Domaines\Sondages\Sondages;
use App\Http\Middleware\PosteDeCaisse;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // HelloAsso n'est pas encore branché : à remplacer par la vraie classe (étape 7).
        $this->app->bind(PaiementEnLigne::class, PaiementEnLigneNonConfigure::class);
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

        // migrate:fresh et db:wipe ne vident que la base principale : on vide
        // aussi la base du compte 2 (MP), sinon ses tables restent en place.
        Event::listen(CommandStarting::class, function (CommandStarting $event) {
            if (in_array($event->command, ['migrate:fresh', 'db:wipe'], true)) {
                Schema::connection('mp')->dropAllTables();
            }
        });

        // Les actions Livewire de l'écran caisse repassent par la vérification du PC.
        Livewire::addPersistentMiddleware([PosteDeCaisse::class]);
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
        Gate::define('gerer-comptes', fn (Pg $pg) => $pg->aLaPermission(Permission::GererComptes));
        Gate::define('imposer-sans-alcool', fn (Pg $pg) => $pg->aLaPermission(Permission::ImposerSansAlcool));
        Gate::define('voir-tuysse', fn (Pg $pg) => $pg->aLaPermission(Permission::VoirTuysse));
        Gate::define('voir-qveur', fn (Pg $pg) => $pg->aLaPermission(Permission::VoirQveur));
        Gate::define('gerer-sondages', fn (Pg $pg) => app(Sondages::class)->peutGererDesSondages($pg));
        Gate::define('reglages-avances', fn (Pg $pg) => $pg->aLaPermission(Permission::ReglagesAvances));
        Gate::define('gerer-role', fn (Pg $pg, Role $role) => app(GestionRoles::class)->peutGerer($pg, $role));
    }
}
