<?php

use App\Domaines\Argent\SchemaJournal;
use Illuminate\Database\Migrations\Migration;

/**
 * Les mêmes index pour le compte 2 (MP), dans sa base séparée (connexion « mp »).
 */
return new class extends Migration
{
    protected $connection = 'mp';

    public function up(): void
    {
        SchemaJournal::ajouterIndexDeDate($this->getConnection());
    }

    public function down(): void
    {
        SchemaJournal::retirerIndexDeDate($this->getConnection());
    }
};
