<?php

use App\Domaines\Argent\SchemaJournal;
use Illuminate\Database\Migrations\Migration;

/**
 * Envois entre PG du compte 1 (Asso), à côté de son journal (§ 3.9).
 * Même table sur le compte 2 : voir la migration suivante et SchemaJournal.
 */
return new class extends Migration
{
    public function up(): void
    {
        SchemaJournal::ajouterEnvois($this->getConnection());
    }

    public function down(): void
    {
        SchemaJournal::retirerEnvois($this->getConnection());
    }
};
