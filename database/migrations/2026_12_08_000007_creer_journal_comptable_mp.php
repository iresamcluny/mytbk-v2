<?php

use App\Domaines\Argent\SchemaJournal;
use Illuminate\Database\Migrations\Migration;

/**
 * Journal comptable de l'entité MP (compte 2), dans sa base séparée
 * (connexion « mp »), pour que la purge annuelle s'applique à elle seule.
 */
return new class extends Migration
{
    protected $connection = 'mp';

    public function up(): void
    {
        SchemaJournal::creer($this->getConnection());
    }

    public function down(): void
    {
        SchemaJournal::supprimer($this->getConnection());
    }
};
