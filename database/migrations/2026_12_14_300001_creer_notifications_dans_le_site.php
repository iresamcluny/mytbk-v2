<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notifications affichées dans le site (bandeau d'accueil) + choix du PG de
 * recevoir aussi un mail. Le mail est désactivé par défaut : les messages
 * (« sans mail ni SMS », § 7.5) s'affichent d'abord dans MyTBK.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        Schema::table('pg', function (Blueprint $table) {
            $table->boolean('notifications_mail')->default(false)->after('telephone_masque');
        });
    }

    public function down(): void
    {
        Schema::table('pg', function (Blueprint $table) {
            $table->dropColumn('notifications_mail');
        });
        Schema::dropIfExists('notifications');
    }
};
