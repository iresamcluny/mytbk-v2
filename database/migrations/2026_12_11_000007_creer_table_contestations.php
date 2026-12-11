<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Contestations d'un buquage (§ 3.12) : le PG, ou le zident du service pour
 * un buquage de harpag's, demande une vérification au trésorier de l'entité,
 * qui répond sous quelques jours. Si c'est accepté, la correction se fait par
 * contre-écriture dans le journal ; la contestation n'écrit jamais d'argent.
 *
 * Le mouvement est dans la base de son entité (Asso ou MP) : pas de clé
 * étrangère, on garde l'entité et le numéro.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contestations', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('entite')->comment('Voir Entite : la base du mouvement');
            $table->unsignedBigInteger('mouvement_id');
            $table->string('cle_unique', 40)->nullable()->unique()->comment('entite-mouvement : un buquage ne se conteste qu\'une fois (libérée si la demande est retirée)');
            $table->foreignId('pg_id')->constrained('pg')->comment('Le compte débité');
            $table->foreignId('demandeur_pg_id')->constrained('pg')->comment('Le PG, ou le zident du service');
            $table->foreignId('pians_id')->nullable()->constrained('pians')->comment('Le bar ou le service du buquage');
            $table->unsignedBigInteger('operateur_pg_id')->nullable()->comment('Le serveur ou le harpag\'s qui a buqué');
            $table->bigInteger('montant_centimes')->comment('Le montant débité, positif');
            $table->string('description', 255)->nullable()->comment('Ce que le PG voyait dans son historique');
            $table->string('motif', 300)->comment('Le motif du demandeur : texte libre, effacé à l\'anonymisation');
            $table->string('statut', 20)->default('ouverte')->index();
            $table->timestamp('echeance_le')->comment('Réponse attendue avant cette date');
            $table->string('reponse', 500)->nullable();
            $table->foreignId('traitee_par_pg_id')->nullable()->constrained('pg');
            $table->timestamp('traitee_le')->nullable();
            $table->unsignedBigInteger('contre_ecriture_id')->nullable()->comment('Le mouvement d\'annulation, si acceptée');
            $table->timestamps();

            $table->index(['entite', 'statut']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contestations');
    }
};
