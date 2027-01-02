<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('niveaux', function (Blueprint $table) {
            $table->date('expire_le')->nullable()->comment('Dernier jour : le lendemain, les membres du niveau sortent du rôle');
            $table->date('rappel_le')->nullable()->comment('Prochain rappel aux chef² de vérifier le niveau');
            $table->string('rappel_repetition', 20)->nullable()->comment('Null : un seul rappel');
        });
    }

    public function down(): void
    {
        Schema::table('niveaux', function (Blueprint $table) {
            $table->dropColumn(['expire_le', 'rappel_le', 'rappel_repetition']);
        });
    }
};
