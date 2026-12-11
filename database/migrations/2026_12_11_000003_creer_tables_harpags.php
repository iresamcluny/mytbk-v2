<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Harpag's (§ 4.1) : buquer au nom d'un service.
 *
 * - `services_harpags` : les services (C-vis, bb, gala…) pour lesquels une
 *   série harpag's (un rôle) a le droit de buquer. Réglé par l'admin iresam.
 * - `lots_buquage` : un import CSV de buquages. Le fichier d'origine est
 *   conservé, et le lot est annulable d'un bloc. Les mouvements du lot
 *   portent son numéro dans `mouvements.lot_id` (dans la base de l'entité).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('services_harpags', function (Blueprint $table) {
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->foreignId('pians_id')->constrained('pians')->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->primary(['role_id', 'pians_id']);
        });

        Schema::create('lots_buquage', function (Blueprint $table) {
            $table->id();
            $table->foreignId('role_id')->constrained('roles');
            $table->foreignId('pians_id')->constrained('pians')->comment('Service bénéficiaire');
            $table->unsignedTinyInteger('entite')->comment('Voir Entite : le compte débité');
            $table->foreignId('auteur_pg_id')->constrained('pg');
            $table->string('nom_fichier');
            $table->string('empreinte_fichier', 64)->index()->comment('SHA-256 du fichier, pour détecter un double import');
            $table->longText('contenu_fichier')->comment('Fichier d\'origine conservé');
            $table->unsignedInteger('nombre_lignes');
            $table->bigInteger('total_centimes')->comment('Total débité par le lot, en centimes');
            $table->timestamp('annule_le')->nullable();
            $table->foreignId('annule_par_pg_id')->nullable()->constrained('pg');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lots_buquage');
        Schema::dropIfExists('services_harpags');
    }
};
