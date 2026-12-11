<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * « Sans alcool » encadré : une durée, une personne de confiance qui peut
 * lever avant la fin, et la trace de qui l'a imposé. `avec_alcool` reste la
 * seule colonne lue par la caisse.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pg', function (Blueprint $table) {
            $table->dateTime('sans_alcool_jusqu_au')->nullable()->comment('Fin du « sans alcool ». Vide = pas de date (levé seulement à la main)');
            $table->foreignId('personne_confiance_id')->nullable()->constrained('pg')->nullOnDelete()->comment('Peut lever le « sans alcool » avant la fin');
            $table->foreignId('sans_alcool_impose_par_id')->nullable()->constrained('pg')->nullOnDelete()->comment('Rempli si « sans alcool » imposé par un rôle : le PG ne peut pas le lever');
        });
    }

    public function down(): void
    {
        Schema::table('pg', function (Blueprint $table) {
            $table->dropConstrainedForeignId('personne_confiance_id');
            $table->dropConstrainedForeignId('sans_alcool_impose_par_id');
            $table->dropColumn('sans_alcool_jusqu_au');
        });
    }
};
