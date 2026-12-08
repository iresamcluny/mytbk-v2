<?php

use App\Domaines\Argent\SchemaJournal;
use Illuminate\Database\Migrations\Migration;

/**
 * Mode absence du compte 1 (Asso) : le PG bloque lui-même ses débits.
 * Même colonne sur le compte 2 : voir la migration suivante et SchemaJournal.
 */
return new class extends Migration
{
    public function up(): void
    {
        SchemaJournal::ajouterModeAbsence($this->getConnection());
    }

    public function down(): void
    {
        SchemaJournal::retirerModeAbsence($this->getConnection());
    }
};
