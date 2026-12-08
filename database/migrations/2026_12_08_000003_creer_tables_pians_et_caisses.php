<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pian's : les bars et les services (bb, foy's, zapointe, C-vis, micromarché…).
 * Chaque pian's appartient à une seule entité comptable (Asso ou MP).
 *
 * Caisses : un PC de bar, en mode kiosque, lié à la machine par un jeton.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pians', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->string('slug')->unique();
            $table->unsignedTinyInteger('entite')->comment('1 = Asso (compte 1), 2 = MP (compte 2) : voir Entite');
            $table->boolean('a_une_caisse')->default(false)->comment('Local avec une caisse (bb, foy\'s, zapointe…)');
            $table->boolean('actif')->default(true);
            $table->unsignedBigInteger('ancien_id')->nullable()->unique()->comment('Identifiant dans l\'ancienne table users');
            $table->timestamps();
        });

        Schema::create('caisses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pians_id')->constrained('pians');
            $table->string('nom')->comment('Par exemple « Caisse bb 1 »');
            $table->string('jeton_hash', 64)->nullable()->unique()->comment('SHA-256 du jeton enregistré sur le PC');
            $table->string('code_enrolement_hash', 64)->nullable()->comment('SHA-256 du code à usage unique pour enregistrer le PC');
            $table->timestamp('code_enrolement_expire_le')->nullable();
            $table->timestamp('enrolee_le')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamp('derniere_activite_le')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('caisses');
        Schema::dropIfExists('pians');
    }
};
