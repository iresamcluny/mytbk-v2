<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Biaude 3D : les nouvelles pièces ont des noms plus longs (« poche_haut_gauche », « manche_droite_2 »). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('biaude_images', function (Blueprint $table) {
            $table->string('piece', 30)->comment('zados, col, rallonge, fanal_…, poche_…, manche_…_n, patch_n')->change();
        });
    }

    public function down(): void
    {
        Schema::table('biaude_images', function (Blueprint $table) {
            $table->string('piece', 10)->comment('zados, col ou rallonge')->change();
        });
    }
};
