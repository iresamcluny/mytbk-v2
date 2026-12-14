<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pg', function (Blueprint $table) {
            $table->json('accueil_raccourcis')->nullable()->comment('Raccourcis choisis par le PG pour son accueil, dans l\'ordre (clés de RaccourcisAccueil)');
            $table->json('accueil_blocs_caches')->nullable()->comment('Blocs de l\'accueil que le PG a choisi de cacher (clés de BlocsAccueil)');
        });
    }

    public function down(): void
    {
        Schema::table('pg', function (Blueprint $table) {
            $table->dropColumn(['accueil_raccourcis', 'accueil_blocs_caches']);
        });
    }
};
