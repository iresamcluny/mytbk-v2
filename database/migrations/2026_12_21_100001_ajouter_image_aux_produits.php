<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('produits', function (Blueprint $table) {
            $table->string('image', 120)->nullable()->after('couleur')->comment('Image de la tuile (logo de la bière…) : chemin du fichier hors du dossier public, écrit par ImagesConso');
        });
    }

    public function down(): void
    {
        Schema::table('produits', function (Blueprint $table) {
            $table->dropColumn('image');
        });
    }
};
