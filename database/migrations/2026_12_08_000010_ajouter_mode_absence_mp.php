<?php

use App\Domaines\Argent\SchemaJournal;
use Illuminate\Database\Migrations\Migration;

/**
 * Mode absence du compte 2 (MP), dans sa base séparée (connexion « mp »).
 */
return new class extends Migration
{
    protected $connection = 'mp';

    public function up(): void
    {
        SchemaJournal::ajouterModeAbsence($this->getConnection());
    }

    public function down(): void
    {
        SchemaJournal::retirerModeAbsence($this->getConnection());
    }
};
