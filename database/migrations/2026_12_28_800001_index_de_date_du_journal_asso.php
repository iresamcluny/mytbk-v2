<?php

use App\Domaines\Argent\SchemaJournal;
use Illuminate\Database\Migrations\Migration;

/**
 * Index « bar et date » du journal du compte 1 (Asso) : aucun résultat ne change,
 * les écrans restent rapides avec des années d'historique. Voir SchemaJournal.
 */
return new class extends Migration
{
    public function up(): void
    {
        SchemaJournal::ajouterIndexDeDate($this->getConnection());
    }

    public function down(): void
    {
        SchemaJournal::retirerIndexDeDate($this->getConnection());
    }
};
