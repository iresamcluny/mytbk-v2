<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Montrer sa biaude : par un lien, ou au Zagrisoscope (la page de toutes les
 * biaudes partagées). Ce qui est montré est une copie figée de l'apparence,
 * dans la même table, avec un genre et un jeton. Au Zagrisoscope : une biaude
 * par PG, avec son accord daté, et des « j'aime ».
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('biaude_apparences', function (Blueprint $table) {
            $table->string('genre', 12)->default('apparence')->after('pg_id')->comment('apparence (la sienne), lien ou zagrisoscope (copies montrées)');
            $table->string('jeton', 24)->nullable()->unique()->after('genre')->comment('Dans l\'adresse d\'une copie montrée');
            // Le nouvel index d'abord : la clé étrangère de pg_id s'appuie sur l'ancien.
            $table->unique(['pg_id', 'genre', 'nom']);
        });
        Schema::table('biaude_apparences', fn (Blueprint $table) => $table->dropUnique(['pg_id', 'nom']));

        Schema::create('biaude_partages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pg_id')->unique()->constrained('pg')->cascadeOnDelete();
            $table->foreignId('apparence_id')->constrained('biaude_apparences')->cascadeOnDelete();
            $table->string('bande', 30)->nullable()->comment('Clé de Bandes::LISTE, pour filtrer');
            $table->boolean('inspirer')->default(false)->comment('Les autres peuvent reprendre ses galons et ses couleurs');
            $table->timestamp('accord_le')->comment('Quand le PG a accepté de montrer sa biaude');
            $table->timestamps();
        });

        Schema::create('biaude_jaime', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partage_id')->constrained('biaude_partages')->cascadeOnDelete();
            $table->foreignId('pg_id')->constrained('pg')->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->unique(['partage_id', 'pg_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('biaude_jaime');
        Schema::dropIfExists('biaude_partages');
        Schema::table('biaude_apparences', function (Blueprint $table) {
            $table->unique(['pg_id', 'nom']);
        });
        Schema::table('biaude_apparences', function (Blueprint $table) {
            $table->dropUnique(['pg_id', 'genre', 'nom']);
            $table->dropColumn(['genre', 'jeton']);
        });
    }
};
