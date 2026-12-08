<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Réglages métier modifiés depuis l'admin. Les valeurs par défaut sont dans
 * config/mytbk.php : une ligne n'existe ici que si la valeur a été changée.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reglages', function (Blueprint $table) {
            $table->string('cle')->primary();
            $table->json('valeur');
            $table->foreignId('modifie_par_pg_id')->nullable()->constrained('pg');
            $table->timestamps();
        });

        Schema::create('historique_reglages', function (Blueprint $table) {
            $table->id();
            $table->string('cle')->index();
            $table->json('ancienne_valeur')->nullable();
            $table->json('nouvelle_valeur');
            $table->foreignId('auteur_pg_id')->nullable()->constrained('pg');
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('historique_reglages');
        Schema::dropIfExists('reglages');
    }
};
