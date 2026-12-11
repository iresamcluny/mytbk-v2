<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Listes de buquage (§ 4.1) : un bar prépare une liste (cotisation, soirée,
 * pulls…) que les harpag's de son entité valident. À la validation, les
 * buquages s'enregistrent comme un lot (`lots_buquage`), annulable d'un bloc.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listes_buquage', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pians_id')->constrained('pians')->comment('Le bar ou service qui soumet, et pour qui on buque');
            $table->unsignedTinyInteger('entite')->comment('Voir Entite : le compte débité');
            $table->foreignId('auteur_pg_id')->constrained('pg');
            $table->string('description', 120);
            $table->unsignedInteger('montant_unitaire_centimes');
            $table->string('statut', 20)->index()->comment('Voir StatutListe');
            $table->foreignId('traite_par_pg_id')->nullable()->constrained('pg');
            $table->timestamp('traite_le')->nullable();
            $table->string('motif_refus', 200)->nullable();
            $table->foreignId('lot_id')->nullable()->constrained('lots_buquage')->comment('Le lot créé à la validation');
            $table->timestamps();
        });

        Schema::create('lignes_liste_buquage', function (Blueprint $table) {
            $table->id();
            $table->foreignId('liste_id')->constrained('listes_buquage')->cascadeOnDelete();
            $table->foreignId('pg_id')->constrained('pg');
            $table->unsignedSmallInteger('quantite');

            $table->unique(['liste_id', 'pg_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lignes_liste_buquage');
        Schema::dropIfExists('listes_buquage');
    }
};
