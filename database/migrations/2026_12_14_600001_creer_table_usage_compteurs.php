<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mesure d'usage anonyme : un compteur par jour, par type et par clé.
 * Volontairement SANS colonne de personne : on ne saura jamais qui a cliqué.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('usage_compteurs', function (Blueprint $table) {
            $table->id();
            $table->date('jour');
            $table->string('type', 10); // page | clic | choix
            $table->string('cle', 80);
            $table->unsignedInteger('total')->default(0);
            $table->unique(['jour', 'type', 'cle']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('usage_compteurs');
    }
};
