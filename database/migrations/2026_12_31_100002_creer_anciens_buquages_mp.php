<?php

use App\Domaines\Argent\SchemaJournal;
use Illuminate\Database\Migrations\Migration;

/**
 * Historique repris de l'ancien Buqueur, compte 2 (MP), dans sa base séparée :
 * il part avec la purge annuelle, comme le reste du journal MP.
 */
return new class extends Migration
{
    protected $connection = 'mp';

    public function up(): void
    {
        SchemaJournal::ajouterAnciensBuquages($this->getConnection());
    }

    public function down(): void
    {
        SchemaJournal::retirerAnciensBuquages($this->getConnection());
    }
};
