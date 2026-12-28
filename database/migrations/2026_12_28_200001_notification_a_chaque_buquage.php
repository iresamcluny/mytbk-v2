<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pg', function (Blueprint $table) {
            $table->boolean('notifications_buquage')->default(false)->comment('Le PG veut être prévenu à chaque buquage (éteint par défaut)');
        });
    }

    public function down(): void
    {
        Schema::table('pg', function (Blueprint $table) {
            $table->dropColumn('notifications_buquage');
        });
    }
};
