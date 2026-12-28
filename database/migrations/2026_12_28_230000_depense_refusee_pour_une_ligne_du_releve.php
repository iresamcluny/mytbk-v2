<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Un rapprochement défait à la main ne doit pas revenir tout seul au prochain relevé. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lignes_releve', function (Blueprint $table) {
            $table->foreignId('depense_refusee_id')->nullable()->after('depense_cb_id')->comment('Dernière dépense détachée à la main : le rapprochement automatique ne la reprend pas')->constrained('depenses_cb');
        });
    }

    public function down(): void
    {
        Schema::table('lignes_releve', function (Blueprint $table) {
            $table->dropConstrainedForeignId('depense_refusee_id');
        });
    }
};
