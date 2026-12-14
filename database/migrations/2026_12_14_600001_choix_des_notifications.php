<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pg', function (Blueprint $table) {
            $table->json('notifications_coupees')->nullable()->comment('Familles de notifications que le PG a coupées dans Mon compte (valeurs de TypeNotification)');
        });

        Schema::table('sondages', function (Blueprint $table) {
            $table->timestamp('rappel_envoye_le')->nullable()->comment('Rappel « plus que 24 h » envoyé aux non-votants');
            $table->timestamp('blocage_annonce_le')->nullable()->comment('Non-votants d\'un sondage obligatoire prévenus que leur conso est bloquée');
        });
    }

    public function down(): void
    {
        Schema::table('pg', function (Blueprint $table) {
            $table->dropColumn('notifications_coupees');
        });
        Schema::table('sondages', function (Blueprint $table) {
            $table->dropColumn(['rappel_envoye_le', 'blocage_annonce_le']);
        });
    }
};
