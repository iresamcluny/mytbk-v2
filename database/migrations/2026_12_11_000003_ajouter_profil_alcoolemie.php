<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Poids et sexe, facultatifs, pour l'alcoolémie estimée (§ 2.7).
 * Donnée sensible : voir docs/rgpd.md. Le PG les saisit lui-même.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pg', function (Blueprint $table) {
            $table->unsignedSmallInteger('poids_kg')->nullable()->comment('Facultatif, saisi par le PG. Vide = poids moyen des réglages');
            $table->string('sexe', 1)->nullable()->comment('Facultatif : h ou f. Vide = coefficient neutre des réglages');
            $table->dateTime('profil_alcool_modifie_le')->nullable()->comment('Dernier changement de poids ou de sexe par le PG (au plus un par semaine). Gardée quand il efface son profil');
        });
    }

    public function down(): void
    {
        Schema::table('pg', function (Blueprint $table) {
            $table->dropColumn(['poids_kg', 'sexe', 'profil_alcool_modifie_le']);
        });
    }
};
