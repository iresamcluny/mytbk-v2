<?php

use App\Domaines\Argent\SchemaJournal;
use Illuminate\Database\Migrations\Migration;

/**
 * Historique repris de l'ancien Buqueur, compte 1 (Asso) : à côté du journal,
 * jamais dedans. Il ne compte pas dans les soldes (voir SchemaJournal).
 */
return new class extends Migration
{
    public function up(): void
    {
        SchemaJournal::ajouterAnciensBuquages($this->getConnection());
    }

    public function down(): void
    {
        SchemaJournal::retirerAnciensBuquages($this->getConnection());
    }
};
