<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Un pian's « en libre-service » (le micromarché) : les PG y achètent avec
 * leur téléphone, sans serveur ni caisse (§ 5 ter de la conception).
 * Le pian's « micromarche » des anciennes données est marqué d'office.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pians', function (Blueprint $table) {
            $table->boolean('libre_service')->default(false)->comment('Vendu en libre-service sur le téléphone du PG (micromarché), sans caisse');
        });

        DB::table('pians')->where('slug', 'micromarche')->update(['libre_service' => true]);
    }

    public function down(): void
    {
        Schema::table('pians', function (Blueprint $table) {
            $table->dropColumn('libre_service');
        });
    }
};
