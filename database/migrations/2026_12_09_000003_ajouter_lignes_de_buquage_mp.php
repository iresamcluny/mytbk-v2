<?php

use App\Domaines\Argent\SchemaJournal;
use Illuminate\Database\Migrations\Migration;

/**
 * Détail des ventes du compte 2 (MP), dans sa base séparée (connexion « mp ») :
 * il part avec la purge annuelle, comme le reste du journal MP.
 */
return new class extends Migration
{
    protected $connection = 'mp';

    public function up(): void
    {
        SchemaJournal::ajouterLignesDeBuquage($this->getConnection());
    }

    public function down(): void
    {
        SchemaJournal::retirerLignesDeBuquage($this->getConnection());
    }
};
