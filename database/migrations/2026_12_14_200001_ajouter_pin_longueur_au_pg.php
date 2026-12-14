<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pg', function (Blueprint $table) {
            $table->unsignedTinyInteger('pin_longueur')->nullable()->after('pin_hmac')->comment('Nombre de chiffres du PIN serveur généré');
        });

        // Les PIN déjà générés avaient 6 chiffres.
        DB::table('pg')->whereNotNull('pin_hmac')->update(['pin_longueur' => 6]);
    }

    public function down(): void
    {
        Schema::table('pg', function (Blueprint $table) {
            $table->dropColumn('pin_longueur');
        });
    }
};
