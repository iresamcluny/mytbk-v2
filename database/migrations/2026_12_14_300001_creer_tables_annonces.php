<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Annonces : un texte avec des images, publié par ceux qui en ont le droit.
 * Une annonce normale s'affiche sur l'accueil ; une annonce importante
 * s'affiche en plus à la connexion, comme la charte, jusqu'à ce que le PG
 * clique « J'ai lu » (une fois par PG).
 *
 * Les images sont gardées HORS du dossier public (disque local) et servies par
 * un contrôleur qui vérifie le droit de les voir : voir ImagesAnnonce.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('annonces', function (Blueprint $table) {
            $table->id();
            $table->string('titre', 120);
            $table->text('texte')->nullable()->comment('Markdown limité (gras, listes, liens), sans HTML');
            $table->boolean('importante')->default(false)->comment('Affichée à la connexion jusqu\'à « J\'ai lu »');
            $table->string('statut', 20)->default('brouillon')->index();
            $table->timestamp('debut_le')->nullable()->comment('Pas avant cet instant ; vide = dès la publication');
            $table->timestamp('fin_le')->nullable()->comment('Plus après cet instant ; vide = jusqu\'au retrait');
            $table->timestamp('publiee_le')->nullable();
            $table->foreignId('auteur_pg_id')->constrained('pg');
            $table->timestamps();
        });

        Schema::create('annonce_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('annonce_id')->constrained('annonces')->cascadeOnDelete();
            $table->string('fichier', 150)->comment('Chemin sur le disque local, jamais public');
            $table->string('mime', 30);
            $table->unsignedSmallInteger('largeur');
            $table->unsignedSmallInteger('hauteur');
            $table->unsignedInteger('taille');
            $table->unsignedSmallInteger('ordre')->default(0);
            $table->string('alt', 150)->nullable()->comment('Description pour les lecteurs d\'écran');
            $table->timestamps();
        });

        // Qui a cliqué « J'ai lu » sur une annonce importante (donnée personnelle : export, effacement, purge).
        Schema::create('lectures_annonce', function (Blueprint $table) {
            $table->foreignId('annonce_id')->constrained('annonces')->cascadeOnDelete();
            $table->foreignId('pg_id')->constrained('pg')->cascadeOnDelete();
            $table->timestamp('lue_le');
            $table->primary(['annonce_id', 'pg_id']);
            $table->index('pg_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lectures_annonce');
        Schema::dropIfExists('annonce_images');
        Schema::dropIfExists('annonces');
    }
};
