<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Le Repro s'active par bar (`pians.repro`), éteint par défaut. Il est allumé
 * ici pour le zapointe, sous toutes ses écritures, pour qu'il ne le perde pas.
 * Aucune grille de prix ni conso n'est effacée.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pians', function (Blueprint $table) {
            $table->boolean('repro')->default(false)->after('boutique')->comment('Vend du Repro (photocopies)');
        });

        DB::table('pians')
            ->whereRaw("REPLACE(REPLACE(REPLACE(LOWER(nom), '-', ''), ' ', ''), '_', '') = 'zapointe'")
            ->update(['repro' => true]);
    }

    public function down(): void
    {
        Schema::table('pians', fn (Blueprint $table) => $table->dropColumn('repro'));
    }
};
