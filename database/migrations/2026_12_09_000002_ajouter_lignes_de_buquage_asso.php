<?php

use App\Domaines\Argent\SchemaJournal;
use Illuminate\Database\Migrations\Migration;

/**
 * Détail des ventes du compte 1 (Asso) : une ligne par conso d'un buquage.
 */
return new class extends Migration
{
    public function up(): void
    {
        SchemaJournal::ajouterLignesDeBuquage($this->getConnection());
    }

    public function down(): void
    {
        SchemaJournal::retirerLignesDeBuquage($this->getConnection());
    }
};
