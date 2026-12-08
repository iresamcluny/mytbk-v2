<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Groupes de PG (promo, événement, libre) et lots d'import de comptes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('groupes', function (Blueprint $table) {
            $table->id();
            $table->string('nom')->unique();
            $table->string('type', 20)->comment('promo, evenement, libre : voir TypeGroupe');
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('groupe_pg', function (Blueprint $table) {
            $table->foreignId('groupe_id')->constrained('groupes')->cascadeOnDelete();
            $table->foreignId('pg_id')->constrained('pg');
            $table->timestamp('created_at')->useCurrent();
            $table->primary(['groupe_id', 'pg_id']);
        });

        Schema::create('imports_comptes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('auteur_pg_id')->constrained('pg');
            $table->string('nom_fichier');
            $table->string('empreinte_fichier', 64)->index()->comment('SHA-256 du fichier, pour détecter un double import');
            $table->longText('contenu_fichier')->comment('Fichier d\'origine conservé');
            $table->unsignedInteger('nombre_comptes');
            $table->date('expire_le')->nullable()->comment('Comptes temporaires du lot');
            $table->timestamp('annule_le')->nullable();
            $table->foreignId('annule_par_pg_id')->nullable()->constrained('pg');
            $table->timestamps();
        });

        Schema::table('pg', function (Blueprint $table) {
            $table->foreignId('import_id')->nullable()->after('ancien_id')->constrained('imports_comptes');
        });
    }

    public function down(): void
    {
        Schema::table('pg', function (Blueprint $table) {
            $table->dropConstrainedForeignId('import_id');
        });
        Schema::dropIfExists('imports_comptes');
        Schema::dropIfExists('groupe_pg');
        Schema::dropIfExists('groupes');
    }
};
