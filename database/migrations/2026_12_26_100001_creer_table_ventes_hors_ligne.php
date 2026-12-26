<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ventes_hors_ligne', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique()->comment('Le même que celui du mouvement : une vente ne compte qu’une fois');
            $table->string('origine', 10)->comment('caisse (gardée pendant une coupure) ou papier (feuille importée)');
            $table->string('entite', 10);
            $table->foreignId('pians_id')->constrained('pians');
            $table->unsignedBigInteger('caisse_id')->nullable();
            $table->unsignedBigInteger('pg_id')->nullable()->index();
            $table->unsignedBigInteger('serveur_pg_id')->nullable();
            $table->dateTime('effectue_le', 3)->comment('Heure réelle de la vente');
            $table->json('lignes');
            $table->integer('total_centimes');
            $table->string('statut', 12)->comment('enregistree, refusee (à traiter) ou classee');
            $table->string('motif_refus', 500)->nullable();
            $table->unsignedBigInteger('mouvement_id')->nullable();
            $table->string('note', 200)->nullable()->comment('Pourquoi elle a été classée sans être buquée');
            $table->unsignedBigInteger('traitee_par_pg_id')->nullable();
            $table->dateTime('traitee_le')->nullable();
            $table->dateTime('recue_le')->comment('Heure d’arrivée sur le serveur');

            $table->index(['pians_id', 'statut']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ventes_hors_ligne');
    }
};
