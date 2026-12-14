<?php

use App\Domaines\Argent\SchemaJournal;
use Illuminate\Database\Migrations\Migration;

/**
 * Envois entre PG du compte 2 (MP), dans sa base séparée (connexion « mp ») :
 * ils partent avec la purge annuelle, comme le reste du journal MP.
 */
return new class extends Migration
{
    protected $connection = 'mp';

    public function up(): void
    {
        SchemaJournal::ajouterEnvois($this->getConnection());
    }

    public function down(): void
    {
        SchemaJournal::retirerEnvois($this->getConnection());
    }
};
