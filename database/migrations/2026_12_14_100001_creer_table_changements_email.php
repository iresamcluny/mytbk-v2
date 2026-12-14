<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Changement d'adresse mail demandé par un PG, en attente de confirmation
 * (lien reçu sur la nouvelle adresse). Une seule demande à la fois par PG.
 * Donnée personnelle : effacée à l'anonymisation, registre dans docs/rgpd.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('changements_email', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pg_id')->unique()->constrained('pg')->cascadeOnDelete();
            $table->string('nouvel_email');
            $table->string('jeton_hash', 64);
            $table->dateTime('expire_le');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('changements_email');
    }
};
