<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Données personnelles (§ 2.7) : acceptation de la charte, demandes
 * d'effacement, et date d'anonymisation d'un compte.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Une ligne par version de la charte acceptée par un PG.
        Schema::create('acceptations_charte', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pg_id')->constrained('pg');
            $table->string('version', 20)->comment('Version de la charte acceptée, voir App\\Domaines\\Rgpd\\Charte::VERSION');
            $table->timestamp('acceptee_le')->useCurrent();

            $table->unique(['pg_id', 'version']);
        });

        // Le PG demande l'effacement de ses données ; un admin iresam traite la demande.
        Schema::create('demandes_effacement', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pg_id')->constrained('pg');
            $table->timestamp('demandee_le')->useCurrent();
            $table->timestamp('retiree_le')->nullable()->comment('Le PG a retiré sa demande');
            $table->timestamp('traitee_le')->nullable();
            $table->foreignId('traitee_par_pg_id')->nullable()->constrained('pg');
            $table->string('decision', 20)->nullable()->comment('anonymise ou refuse');
            $table->string('reponse')->nullable()->comment('Raison d’un refus (solde à régler…), montrée au PG');

            $table->index(['pg_id', 'traitee_le']);
        });

        Schema::table('pg', function (Blueprint $table) {
            $table->timestamp('anonymise_le')->nullable()->after('etat')
                ->comment('Identité effacée (RGPD) : nom, mail, buque… vides. Les mouvements restent, sans nom');
        });
    }

    public function down(): void
    {
        Schema::table('pg', function (Blueprint $table) {
            $table->dropColumn('anonymise_le');
        });
        Schema::dropIfExists('demandes_effacement');
        Schema::dropIfExists('acceptations_charte');
    }
};
