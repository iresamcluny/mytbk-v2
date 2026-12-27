<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pg', function (Blueprint $table) {
            // Pas unique : l'ancienne base a des homonymes, départagés par leur mot de passe.
            $table->string('identifiant')->nullable()->after('email')->index()->comment('Identifiant de connexion de l\'ancien MyTBK');
        });
    }

    public function down(): void
    {
        Schema::table('pg', function (Blueprint $table) {
            $table->dropColumn('identifiant');
        });
    }
};
