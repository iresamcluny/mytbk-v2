<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Annonces et plages d'amphi adressées à certains PG seulement (promos,
 * groupes, rôles, niveaux), avec une notification au choix de celui qui publie.
 * Ce qui existe déjà reste pour tout le monde, sans notification.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('annonces', function (Blueprint $table) {
            $table->boolean('tous_les_pg')->default(true)->comment('Sinon, seules les cibles la voient');
            $table->boolean('notifier')->default(false)->comment('Prévenir les PG visés quand elle arrive en ligne');
            $table->timestamp('notification_envoyee_le')->nullable();
        });

        Schema::table('plages_amphi', function (Blueprint $table) {
            $table->boolean('tous_les_pg')->default(true)->comment('Sinon, seules les cibles la voient et la réservent');
            $table->timestamp('prevenus_le')->nullable()->comment('Notification « créneaux ouverts » envoyée');
        });

        Schema::create('annonce_cibles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('annonce_id')->constrained('annonces')->cascadeOnDelete();
            $table->string('type', 10)->comment('promo, groupe, role ou niveau');
            $table->string('valeur')->comment('La promo, le numéro du groupe ou du rôle, ou le nom du niveau');
            $table->unique(['annonce_id', 'type', 'valeur']);
        });

        Schema::create('plage_amphi_cibles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plage_id')->constrained('plages_amphi')->cascadeOnDelete();
            $table->string('type', 10)->comment('promo, groupe, role ou niveau');
            $table->string('valeur')->comment('La promo, le numéro du groupe ou du rôle, ou le nom du niveau');
            $table->unique(['plage_id', 'type', 'valeur']);
        });

        // Un niveau se vise par son nom (« chef² »), aussi long que niveaux.nom.
        Schema::table('sondage_cibles', function (Blueprint $table) {
            $table->string('valeur')->comment('La promo, le numéro du groupe ou du rôle, ou le nom du niveau')->change();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plage_amphi_cibles');
        Schema::dropIfExists('annonce_cibles');
        Schema::table('plages_amphi', fn (Blueprint $table) => $table->dropColumn(['tous_les_pg', 'prevenus_le']));
        Schema::table('annonces', fn (Blueprint $table) => $table->dropColumn(['tous_les_pg', 'notifier', 'notification_envoyee_le']));
    }
};
