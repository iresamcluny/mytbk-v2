<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Quand un compte est anonymisé, sa participation est effacée mais son bulletin
 * reste, sans nom. On garde seulement leur nombre : sinon un choix aurait plus
 * de votes que de votants (« 200 % »).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sondages', function (Blueprint $table) {
            $table->unsignedInteger('votants_oublies')->default(0)->comment('Votants dans les temps dont le compte a été anonymisé : un nombre, jamais qui');
        });
    }

    public function down(): void
    {
        Schema::table('sondages', fn (Blueprint $table) => $table->dropColumn('votants_oublies'));
    }
};
