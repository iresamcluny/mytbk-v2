<?php

namespace App\Console\Commands;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Droits\Niveau;
use App\Domaines\Droits\Permission;
use App\Domaines\Droits\Role;
use App\Domaines\Historique\Historique;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Premier démarrage, ou secours : crée le rôle « I-Resam » s'il n'existe pas,
 * et y met un PG comme chef². Toutes les autres gestions de rôle se font
 * ensuite dans l'admin.
 */
class CreerAdminIresam extends Command
{
    protected $signature = 'mytbk:creer-admin-iresam {email : Mail du PG (créé s’il n’existe pas)} {--prenom=Admin} {--nom=Iresam}';

    protected $description = 'Crée le rôle I-Resam si besoin et y ajoute un PG comme admin';

    public function handle(): int
    {
        DB::transaction(function () {
            $pg = Pg::firstOrCreate(
                ['email' => mb_strtolower($this->argument('email'))],
                ['prenom' => $this->option('prenom'), 'nom' => $this->option('nom'), 'etat' => EtatCompte::Actif],
            );

            $role = Role::firstOrCreate(['slug' => 'iresam'], [
                'nom' => 'I-Resam',
                'description' => 'Admins iresam : réglages avancés, rôles, comptes.',
                'permissions_autorisees' => array_map(fn (Permission $p) => $p->value, Permission::cases()),
                'gestion_deleguee' => false,
            ]);

            $niveau = Niveau::firstOrCreate(['role_id' => $role->id, 'nom' => 'chef²'], [
                'rang' => 1,
                'est_chef' => true,
                'permissions' => $role->permissions_autorisees,
            ]);

            $role->membres()->updateOrCreate(['pg_id' => $pg->id], ['niveau_id' => $niveau->id]);

            Historique::noter('role.admin_iresam_cree_en_console', $role, ['pg_id' => $pg->id]);

            $this->info("{$pg->email} est admin iresam. Pour définir son mot de passe : « Mot de passe oublié » sur la page de connexion.");
        });

        return self::SUCCESS;
    }
}
