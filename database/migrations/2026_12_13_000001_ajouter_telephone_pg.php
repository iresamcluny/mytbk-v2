<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Annuaire : numéro de téléphone du PG (facultatif) et son choix de le masquer.
 * Donnée personnelle : export, anonymisation et registre (docs/rgpd.md).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pg', function (Blueprint $table) {
            $table->string('telephone', 32)->nullable()->after('email');
            $table->boolean('telephone_masque')->default(false)->after('telephone');
        });
    }

    public function down(): void
    {
        Schema::table('pg', function (Blueprint $table) {
            $table->dropColumn(['telephone', 'telephone_masque']);
        });
    }
};
