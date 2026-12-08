<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Historique des actions : qui a fait quoi, quand, sur quoi.
 * Une ligne ajoutée n'est jamais modifiée ni supprimée.
 * (Les mouvements d'argent ont leur propre journal : table `mouvements`.)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('historique', function (Blueprint $table) {
            $table->id();
            $table->foreignId('auteur_pg_id')->nullable()->constrained('pg')->comment('Vide = action du système (tâche planifiée)');
            $table->string('action', 60)->index()->comment('Par exemple compte.bloque, role.membre_ajoute');
            $table->string('sujet_type', 60)->nullable();
            $table->unsignedBigInteger('sujet_id')->nullable();
            $table->json('details')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['sujet_type', 'sujet_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('historique');
    }
};
