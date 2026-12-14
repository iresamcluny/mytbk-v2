<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pg', function (Blueprint $table) {
            $table->string('accueil_disposition', 20)->nullable()->comment('Disposition des raccourcis de l\'accueil : boutons, liste ou defilant (vide = boutons)');
        });
    }

    public function down(): void
    {
        Schema::table('pg', function (Blueprint $table) {
            $table->dropColumn('accueil_disposition');
        });
    }
};
