<?php

use App\Domaines\Argent\SchemaJournal;
use Illuminate\Database\Migrations\Migration;

/**
 * Journal comptable de l'entité Asso (compte 1), dans la base principale.
 * Le schéma est le même que celui du compte 2 : voir SchemaJournal.
 */
return new class extends Migration
{
    public function up(): void
    {
        SchemaJournal::creer($this->getConnection());
    }

    public function down(): void
    {
        SchemaJournal::supprimer($this->getConnection());
    }
};
