<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Préférences d'affichage de la caisse, par PG qui sert : « Comme d'habitude »
 * et « En ce moment » se montrent ou se cachent depuis « Mon compte ».
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pg', function (Blueprint $table) {
            $table->boolean('caisse_comme_d_habitude')->default(true)->comment('Caisse en mode service : montrer « Comme d\'habitude » sur la fiche du client');
            $table->boolean('caisse_en_ce_moment')->default(false)->comment('Caisse en mode service : montrer la bande « En ce moment » (consos les plus vendues à cette heure)');
        });
    }

    public function down(): void
    {
        Schema::table('pg', function (Blueprint $table) {
            $table->dropColumn(['caisse_comme_d_habitude', 'caisse_en_ce_moment']);
        });
    }
};
