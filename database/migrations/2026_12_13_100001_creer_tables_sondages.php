<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sondages (§ 5 quater) : un PG avec le droit « créer » propose, un PG avec
 * le droit « publier » valide ou refuse, les PG visés votent.
 *
 * ANONYMAT RÉEL : pour un vote anonyme, « X a voté » (sondage_participations,
 * pour l'obligation) et le bulletin (sondage_bulletins) n'ont aucun lien :
 * - le bulletin n'a ni pg_id ni date, et son identifiant est tiré au hasard
 *   (pas d'auto-incrément : l'ordre des lignes ne dit rien sur l'ordre des votes) ;
 * - la participation n'a ni date ni numéro (clé = sondage + PG).
 * On ne peut donc pas retrouver qui a voté quoi, même en base. Pour un vote
 * PUBLIC, le bulletin porte le pg_id (le PG en est prévenu avant de voter).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sondages', function (Blueprint $table) {
            $table->id();
            $table->string('titre', 150);
            $table->text('description')->nullable();
            $table->foreignId('createur_pg_id')->constrained('pg');
            $table->boolean('choix_multiple')->default(false);
            $table->boolean('anonyme')->default(false);
            $table->boolean('resultats_en_direct')->default(false);
            $table->boolean('vote_modifiable')->default(false)->comment('Toujours faux si le vote est anonyme : on ne saurait pas retrouver l\'ancien bulletin');
            $table->boolean('obligatoire')->default(false);
            $table->boolean('tous_les_pg')->default(true)->comment('Sinon, seules les cibles (promos, groupes, rôles) sont visées');
            $table->timestamp('cloture_le')->nullable()->comment('Fin du vote ; aussi le délai du vote obligatoire. Une clôture anticipée la ramène à maintenant');
            $table->string('statut', 20)->default('brouillon')->index();
            $table->string('motif_decision', 300)->nullable()->comment('Raison du refus, de l\'annulation ou de la clôture anticipée');
            $table->timestamp('propose_le')->nullable();
            $table->timestamp('publie_le')->nullable();
            $table->foreignId('decide_par_pg_id')->nullable()->constrained('pg')->comment('Qui a publié ou refusé');
            $table->foreignId('obligation_acceptee_par_pg_id')->nullable()->constrained('pg')->comment('Qui a accepté que ce sondage bloque la conso');
            $table->timestamp('cloture_anticipee_le')->nullable();
            $table->timestamp('donnees_purgees_le')->nullable()->comment('Participations et liens PG-bulletin effacés (RGPD) : le sondage ne bloque plus');
            $table->json('totaux_purges')->nullable()->comment('Votants, PG visés et votes tardifs comptés juste avant la purge, pour que les résultats restent justes');
            $table->timestamps();
        });

        Schema::create('sondage_choix', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sondage_id')->constrained('sondages')->cascadeOnDelete();
            $table->string('libelle', 150);
            $table->unsignedSmallInteger('position');
        });

        Schema::create('sondage_cibles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sondage_id')->constrained('sondages')->cascadeOnDelete();
            $table->string('type', 10)->comment('promo, groupe ou role');
            $table->string('valeur', 60)->comment('La promo (225), ou le numéro du groupe ou du rôle');
            $table->unique(['sondage_id', 'type', 'valeur']);
        });

        Schema::create('sondage_participations', function (Blueprint $table) {
            $table->foreignId('sondage_id')->constrained('sondages')->cascadeOnDelete();
            $table->foreignId('pg_id')->constrained('pg');
            $table->boolean('hors_delai')->default(false)->comment('Voté après la clôture : débloque le PG, ne compte pas');
            $table->primary(['sondage_id', 'pg_id']);
        });

        Schema::create('sondage_bulletins', function (Blueprint $table) {
            $table->char('id', 32)->primary()->comment('Tiré au hasard, jamais séquentiel');
            $table->foreignId('sondage_id')->constrained('sondages')->cascadeOnDelete();
            $table->foreignId('choix_id')->constrained('sondage_choix')->cascadeOnDelete();
            $table->foreignId('pg_id')->nullable()->constrained('pg')->comment('Seulement si le vote est public');
            $table->boolean('hors_delai')->default(false)->comment('Gardé pour mémoire (vote public), jamais compté');
            $table->index(['sondage_id', 'choix_id']);
        });

        Schema::create('sondage_dispenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sondage_id')->constrained('sondages')->cascadeOnDelete();
            $table->foreignId('pg_id')->constrained('pg');
            $table->foreignId('accordee_par_pg_id')->constrained('pg');
            $table->string('motif', 200)->nullable()->comment('Stage, mobilité… : texte libre, effacé à l\'anonymisation');
            $table->timestamps();
            $table->unique(['sondage_id', 'pg_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sondage_dispenses');
        Schema::dropIfExists('sondage_bulletins');
        Schema::dropIfExists('sondage_participations');
        Schema::dropIfExists('sondage_cibles');
        Schema::dropIfExists('sondage_choix');
        Schema::dropIfExists('sondages');
    }
};
