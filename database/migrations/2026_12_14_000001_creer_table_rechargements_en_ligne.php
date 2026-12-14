<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rechargement en ligne par HelloAsso (étape 7) : un paiement commencé par un
 * PG (ou par la caisse, en QR code), puis relu chez HelloAsso avant tout
 * crédit. L'argent n'est jamais ici : le crédit est un mouvement du journal
 * (compte Asso), dont on garde seulement le numéro.
 *
 * Les colonnes uniques garantissent « un paiement = un crédit » : un même
 * paiement HelloAsso (checkout_intent_id, commande_helloasso_id) ne peut
 * créditer qu'une ligne, et une ligne qu'un mouvement.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rechargements_en_ligne', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique()->comment('Notre référence, envoyée à HelloAsso en metadata ; c\'est aussi l\'uuid du mouvement de crédit');
            $table->foreignId('pg_id')->constrained('pg')->comment('Le PG dont le compte Asso sera crédité');
            $table->unsignedInteger('montant_centimes');
            $table->string('origine', 10)->comment('compte = le PG depuis son téléphone ; caisse = QR code affiché par la caisse');
            $table->foreignId('demande_par_pg_id')->nullable()->constrained('pg')->comment('Le serveur qui a affiché le QR code (origine caisse)');
            $table->foreignId('pians_id')->nullable()->constrained('pians')->comment('Le bar de la caisse (origine caisse)');
            $table->string('organisation', 120)->comment('Organisation HelloAsso qui encaisse, figée au moment du paiement');
            $table->boolean('bac_a_sable')->default(false);
            $table->unsignedBigInteger('checkout_intent_id')->nullable()->unique();
            $table->string('lien_paiement', 500)->nullable();
            $table->string('statut', 12)->default('en_attente');
            $table->unsignedBigInteger('commande_helloasso_id')->nullable()->unique()->comment('La commande HelloAsso qui a payé');
            $table->unsignedBigInteger('mouvement_id')->nullable()->unique()->comment('Le crédit au journal Asso (pas de clé étrangère : autre domaine)');
            $table->timestamp('paye_le')->nullable();
            $table->timestamp('abandonne_le')->nullable();
            $table->timestamp('verifie_le')->nullable()->comment('Dernière relecture chez HelloAsso');
            $table->timestamps();

            $table->index(['statut', 'created_at']);
            $table->index(['pg_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rechargements_en_ligne');
    }
};
