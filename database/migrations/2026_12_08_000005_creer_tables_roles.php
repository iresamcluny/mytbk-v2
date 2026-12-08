<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rôles, niveaux et membres (§ 2.1 et 2.1 bis).
 *
 * - Un rôle (« bb », « harpag's HA », « trésorier Asso »…) peut être rattaché
 *   à un pian's et / ou à une entité. L'I-Resam choisit les permissions
 *   AUTORISÉES pour ce rôle.
 * - Chaque rôle a des niveaux (chef², zident, motiv'ss…), du plus haut
 *   (rang 1) au plus bas. Chaque niveau donne une liste de permissions,
 *   prises parmi celles autorisées pour le rôle.
 * - Un membre = un PG dans un rôle, à un niveau.
 *
 * Les permissions sont des codes définis dans le code (enum Permission) :
 * c'est le code qui les vérifie, la base ne fait que les attribuer.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->foreignId('pians_id')->nullable()->constrained('pians')->comment('Portée : un bar ou un service');
            $table->unsignedTinyInteger('entite')->nullable()->comment('Portée : une entité (trésoriers)');
            $table->json('permissions_autorisees')->comment('Codes de permission que l\'I-Resam autorise pour ce rôle');
            $table->boolean('gestion_deleguee')->default(true)->comment('Faux = seuls les admins iresam gèrent ce rôle');
            $table->timestamps();
        });

        Schema::create('niveaux', function (Blueprint $table) {
            $table->id();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->string('nom');
            $table->unsignedSmallInteger('rang')->comment('1 = le plus haut');
            $table->boolean('est_chef')->default(false)->comment('Niveau chef² : gère le rôle');
            $table->json('permissions');
            $table->timestamps();

            $table->unique(['role_id', 'nom']);
        });

        Schema::create('membres_role', function (Blueprint $table) {
            $table->id();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->foreignId('pg_id')->constrained('pg');
            $table->foreignId('niveau_id')->constrained('niveaux');
            $table->timestamps();

            $table->unique(['role_id', 'pg_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('membres_role');
        Schema::dropIfExists('niveaux');
        Schema::dropIfExists('roles');
    }
};
