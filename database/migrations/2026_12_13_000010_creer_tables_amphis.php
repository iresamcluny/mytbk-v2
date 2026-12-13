<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Réservation d'amphi (§ 5 quinquies).
 *
 * - Un amphi est géré par un rôle (le « gestionnaire d'amphi ») : un rôle peut
 *   gérer plusieurs amphis, un amphi n'a qu'un rôle. Sans rôle, seuls les
 *   admins iresam le gèrent.
 * - Une plage est ouverte par le gestionnaire : en dehors, rien n'est réservable.
 * - Une réservation est un créneau dans une plage. Les heures sont des instants
 *   (UTC, comme tout le site) : l'écran les convertit en heure locale.
 * - Le PDF est gardé hors du dossier public, puis effacé après la plage.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('amphis', function (Blueprint $table) {
            $table->id();
            $table->string('nom', 80)->unique();
            $table->string('lieu', 120)->nullable();
            $table->foreignId('role_id')->nullable()->constrained('roles')->nullOnDelete()->comment('Le rôle gestionnaire ; vide = admins iresam seulement');
            $table->boolean('actif')->default(true)->comment('Faux = archivé : plus de nouvelle plage, plus de réservation');
            $table->timestamps();
        });

        Schema::create('plages_amphi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('amphi_id')->constrained('amphis');
            $table->string('titre', 120)->nullable();
            $table->timestamp('debut');
            $table->timestamp('fin');
            $table->foreignId('creee_par_pg_id')->constrained('pg');
            $table->timestamp('annulee_le')->nullable();
            $table->string('annulee_motif', 300)->nullable();
            $table->timestamps();

            $table->index(['amphi_id', 'debut']);
        });

        Schema::create('reservations_amphi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plage_id')->constrained('plages_amphi');
            $table->foreignId('pg_id')->constrained('pg');
            $table->timestamp('debut');
            $table->timestamp('fin');
            $table->string('titre', 120)->comment('Visible de tous les PG dans le calendrier');
            $table->string('description', 1000)->nullable()->comment('Visible du PG et du gestionnaire');
            $table->string('statut', 20)->default('en_attente')->index();
            $table->string('motif', 300)->nullable()->comment('La raison de la dernière annulation ou du dernier déplacement par le gestionnaire');
            $table->foreignId('modifiee_par_pg_id')->nullable()->constrained('pg')->comment('Le dernier PG qui a changé l\'état (le gestionnaire ou le PG lui-même)');
            $table->string('fichier_chemin')->nullable()->comment('Disque privé ; vidé avec le fichier à la purge');
            $table->string('fichier_nom', 150)->nullable();
            $table->unsignedInteger('fichier_taille')->nullable();
            $table->timestamp('fichier_depose_le')->nullable();
            $table->foreignId('fichier_depose_par_pg_id')->nullable()->constrained('pg');
            $table->timestamps();

            $table->index(['plage_id', 'debut']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reservations_amphi');
        Schema::dropIfExists('plages_amphi');
        Schema::dropIfExists('amphis');
    }
};
