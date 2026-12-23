<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * « Ma biaude en 3D » : les apparences enregistrées suivent le PG d'un appareil
 * à l'autre. Les réglages (moutarde, cadrage) sont dans une colonne JSON ; les
 * images (zados, col, rallonge) sont des fichiers nettoyés, hors du dossier public.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('biaude_apparences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pg_id')->constrained('pg')->cascadeOnDelete();
            $table->string('nom', 40);
            $table->json('reglages')->comment('Moutarde (buque, fam\'s, polices, tailles), cadrage, et pour chaque pièce : exemple, image ou rien');
            $table->timestamps();

            $table->unique(['pg_id', 'nom']);
        });

        Schema::create('biaude_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('apparence_id')->constrained('biaude_apparences')->cascadeOnDelete();
            $table->string('piece', 10)->comment('zados, col ou rallonge');
            $table->string('fichier')->comment('Chemin du fichier nettoyé, hors du dossier public');
            $table->string('mime', 30);
            $table->unsignedInteger('taille');
            $table->timestamps();

            $table->unique(['apparence_id', 'piece']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('biaude_images');
        Schema::dropIfExists('biaude_apparences');
    }
};
