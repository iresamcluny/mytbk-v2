<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Quand quelqu'un rend la carte, le trésorier valide ensuite la saisie
 * (dépenses + pièces) : c'est cette validation qui clôture le prêt.
 * Les prêts déjà rendus sont considérés comme validés.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prets_carte', function (Blueprint $table) {
            $table->timestamp('retour_valide_le')->nullable();
            $table->foreignId('retour_valide_par_pg_id')->nullable();
        });

        DB::table('prets_carte')->whereNotNull('rendue_le')->update(['retour_valide_le' => DB::raw('rendue_le')]);
    }

    public function down(): void
    {
        Schema::table('prets_carte', function (Blueprint $table) {
            $table->dropColumn(['retour_valide_le', 'retour_valide_par_pg_id']);
        });
    }
};
