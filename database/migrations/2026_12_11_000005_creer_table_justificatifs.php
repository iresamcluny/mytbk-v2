<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Justificatifs (pièces comptables) : le ticket, la facture ou le bon de
 * commande joint à une dépense. Pour l'instant : une entrée de stock (bon de
 * réception). Les dépenses de la carte bleue viendront s'y rattacher.
 *
 * Le fichier est gardé hors du dossier public ; le harpag's de l'entité du
 * bar le vérifie. « Ticket perdu » est une exception avec un motif.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('justificatifs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pians_id')->nullable()->constrained('pians')->comment('Le bar de la dépense');
            $table->unsignedTinyInteger('entite')->comment('Voir Entite : celle dont les harpag\'s vérifient la pièce');
            $table->foreignId('bon_reception_id')->nullable()->unique()->constrained('bons_reception');
            $table->foreignId('auteur_pg_id')->constrained('pg');
            $table->bigInteger('montant_ttc_centimes')->nullable()->comment('Montant TTC lu sur la pièce, saisi par celui qui la joint');
            $table->string('fichier')->nullable()->comment('Chemin sur le disque privé');
            $table->string('nom_fichier')->nullable();
            $table->string('mime', 100)->nullable();
            $table->unsignedInteger('taille')->nullable();
            $table->string('empreinte', 64)->nullable()->index()->comment('SHA-256 du fichier : repère une même pièce jointe deux fois');
            $table->boolean('ticket_perdu')->default(false);
            $table->string('motif_perdu', 200)->nullable();
            $table->string('statut', 20)->default('a_verifier')->index()->comment('Voir StatutJustificatif');
            $table->string('motif_rejet', 200)->nullable();
            $table->foreignId('verifie_par_pg_id')->nullable()->constrained('pg');
            $table->timestamp('verifie_le')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('justificatifs');
    }
};
