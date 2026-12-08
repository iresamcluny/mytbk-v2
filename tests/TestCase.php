<?php

namespace Tests;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Droits\Niveau;
use App\Domaines\Droits\Permission;
use App\Domaines\Droits\Role;
use App\Domaines\Pians\Pians;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Schema;

abstract class TestCase extends BaseTestCase
{
    /**
     * Avec RefreshDatabase, chaque test tourne dans une transaction annulée
     * à la fin, sur les DEUX bases (principale et compte 2 / MP).
     */
    protected array $connectionsToTransact = [null, 'mp'];

    /**
     * migrate:fresh ne vide que la base principale : on vide aussi la base
     * du compte 2 avant la première migration de la série de tests.
     */
    protected function setUpTraits()
    {
        if (isset(class_uses_recursive(static::class)[RefreshDatabase::class]) && ! RefreshDatabaseState::$migrated) {
            Schema::connection('mp')->dropAllTables();
        }

        return parent::setUpTraits();
    }

    /** Un PG admin iresam (membre du rôle I-Resam). */
    protected function adminIresam(): Pg
    {
        $pg = Pg::factory()->create();
        $role = Role::firstOrCreate(['slug' => 'iresam'], [
            'nom' => 'I-Resam',
            'permissions_autorisees' => array_map(fn (Permission $p) => $p->value, Permission::cases()),
            'gestion_deleguee' => false,
        ]);
        $niveau = Niveau::firstOrCreate(['role_id' => $role->id, 'nom' => 'chef²'], [
            'rang' => 1, 'est_chef' => true, 'permissions' => $role->permissions_autorisees,
        ]);
        $role->membres()->create(['pg_id' => $pg->id, 'niveau_id' => $niveau->id]);

        return $pg;
    }

    /**
     * Donne à un PG un rôle avec ces permissions (raccourci de test, sans
     * passer par GestionRoles).
     *
     * @param  list<Permission>  $permissions
     */
    protected function donnerRole(Pg $pg, array $permissions, ?Pians $pians = null, bool $chef = false): Role
    {
        $codes = array_map(fn (Permission $p) => $p->value, $permissions);
        $role = Role::factory()->create(['pians_id' => $pians?->id, 'permissions_autorisees' => $codes]);
        $niveau = $role->niveaux()->create(['nom' => $chef ? 'chef²' : 'membre', 'rang' => 1, 'est_chef' => $chef, 'permissions' => $codes]);
        $role->membres()->create(['pg_id' => $pg->id, 'niveau_id' => $niveau->id]);

        return $role;
    }
}
