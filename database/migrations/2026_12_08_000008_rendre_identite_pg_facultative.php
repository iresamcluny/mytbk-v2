<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Prénom, nom et mail deviennent facultatifs.
 *
 * Les PG repris de l'ancien Buqueur n'ont que leur buque, leur fam's, leur
 * tabagn's et leur promo : c'est leur identité dans l'asso. Un PG sans mail
 * ne peut pas encore se connecter ; un admin complète son mail plus tard.
 * Voir docs/decisions.md (migration de l'ancienne base).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pg', function (Blueprint $table) {
            $table->string('prenom')->nullable()->change();
            $table->string('nom')->nullable()->change();
            $table->string('email')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('pg', function (Blueprint $table) {
            $table->string('prenom')->nullable(false)->change();
            $table->string('nom')->nullable(false)->change();
            $table->string('email')->nullable(false)->change();
        });
    }
};
