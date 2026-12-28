<?php

use App\Domaines\Argent\SchemaJournal;
use Illuminate\Database\Migrations\Migration;

/** Signaler un envoi au trésorier, compte 1 (Asso). */
return new class extends Migration
{
    public function up(): void
    {
        SchemaJournal::ajouterSignalementDesEnvois($this->getConnection());
    }

    public function down(): void
    {
        SchemaJournal::retirerSignalementDesEnvois($this->getConnection());
    }
};
