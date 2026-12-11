<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * La carte bleue de l'asso (compte Asso seulement, § 4.2) : qui l'a, les
 * dépenses déclarées avec leur pièce, les budgets, et le relevé bancaire
 * importé pour rapprocher chaque ligne d'une dépense déclarée.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('budgets_cb', function (Blueprint $table) {
            $table->id();
            $table->string('intitule', 120);
            $table->bigInteger('montant_centimes')->comment('Enveloppe prévue');
            $table->date('debut')->nullable();
            $table->date('fin')->nullable();
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        Schema::create('depenses_cb', function (Blueprint $table) {
            $table->id();
            $table->foreignId('declarant_pg_id')->constrained('pg');
            $table->bigInteger('montant_centimes')->comment('Montant payé, positif');
            $table->date('depense_le');
            $table->string('commercant', 120);
            $table->string('motif', 200);
            $table->foreignId('budget_id')->nullable()->constrained('budgets_cb');
            $table->timestamp('annulee_le')->nullable()->comment('Retirée par son auteur (retour en arrière) : ne compte plus');
            $table->timestamps();
        });

        Schema::create('releves_bancaires', function (Blueprint $table) {
            $table->id();
            $table->string('nom_fichier', 150);
            $table->string('empreinte', 64)->unique()->comment('SHA-256 du fichier : le même relevé ne s\'importe qu\'une fois');
            $table->foreignId('importe_par_pg_id')->constrained('pg');
            $table->unsignedInteger('nombre_lignes')->default(0);
            $table->unsignedInteger('nombre_ignorees')->default(0);
            $table->timestamps();
        });

        Schema::create('lignes_releve', function (Blueprint $table) {
            $table->id();
            $table->foreignId('releve_id')->constrained('releves_bancaires');
            $table->date('date');
            $table->string('libelle', 200);
            $table->bigInteger('montant_centimes')->comment('Débit, positif');
            $table->string('cle', 64)->unique()->comment('Empreinte date + libellé + montant + rang : une ligne déjà importée est reconnue');
            $table->foreignId('depense_cb_id')->nullable()->unique()->constrained('depenses_cb');
            $table->boolean('rapprochee_auto')->default(false);
            $table->timestamps();
        });

        Schema::create('prets_carte', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pg_id')->constrained('pg')->comment('Qui a la carte');
            $table->foreignId('prete_par_pg_id')->constrained('pg');
            $table->string('note', 120)->nullable();
            $table->timestamp('prete_le');
            $table->timestamp('rendue_le')->nullable();
            $table->timestamps();
        });

        Schema::table('justificatifs', function (Blueprint $table) {
            $table->foreignId('depense_cb_id')->nullable()->unique()->after('bon_reception_id')->constrained('depenses_cb');
        });
    }

    public function down(): void
    {
        Schema::table('justificatifs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('depense_cb_id');
        });
        Schema::dropIfExists('prets_carte');
        Schema::dropIfExists('lignes_releve');
        Schema::dropIfExists('releves_bancaires');
        Schema::dropIfExists('depenses_cb');
        Schema::dropIfExists('budgets_cb');
    }
};
