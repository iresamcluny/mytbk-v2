<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module Commandes : le service burger et tout service qui fonctionne par
 * tickets de commande (§ 5).
 *
 * L'argent n'est jamais ici : une commande payée a un buquage dans le journal
 * comptable de son entité (Asso ou MP). On garde seulement son numéro, sans
 * clé étrangère (le journal est dans une autre base).
 *
 * La carte du service, ce sont les consos (`produits`) du pian's du service.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Un pian's qui a une ligne ici est un service de commandes.
        Schema::create('commande_services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pians_id')->unique()->constrained('pians');
            $table->string('prefixe', 4)->default('B')->comment('Début du numéro de ticket : B-042');
            $table->boolean('ouvert')->default(true)->comment('Fermé = on ne prend plus de commande (les tickets en cours se terminent)');
            $table->string('jeton_ecran', 40)->nullable()->unique()->comment('Adresse secrète de l\'écran public des numéros prêts ; vide = pas d\'écran public');
            $table->timestamps();
        });

        // Options de la carte : « sans oignon », « cuisson saignante », « + bacon ».
        Schema::create('commande_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pians_id')->constrained('pians');
            $table->string('nom', 60);
            $table->string('groupe', 40)->nullable()->comment('Titre d\'un paquet d\'options : Retraits, Cuisson, Suppléments');
            $table->unsignedInteger('supplement_centimes')->default(0);
            $table->boolean('actif')->default(true)->comment('Masquée = plus proposée. Jamais supprimée : les anciennes commandes la citent');
            $table->boolean('en_rupture')->default(false)->comment('Disparaît de la prise de commande jusqu\'à nouvel ordre');
            $table->unsignedSmallInteger('ordre')->default(0);
            $table->timestamps();

            $table->index(['pians_id', 'actif']);
        });

        // Une conso de la carte en rupture : elle disparaît de la prise de commande.
        Schema::create('commande_ruptures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('produit_id')->unique()->constrained('produits');
            $table->foreignId('declaree_par_pg_id')->nullable()->constrained('pg');
            $table->timestamp('declaree_le')->nullable();
        });

        Schema::create('commandes', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique()->comment('Anti double envoi : le même est repris pour le buquage');
            $table->foreignId('pians_id')->constrained('pians');
            $table->date('jour')->comment('Journée de service (change à l\'heure du réglage commandes.heure_nouveau_jour)');
            $table->unsignedSmallInteger('numero');
            $table->string('ticket', 12)->comment('B-042');
            $table->foreignId('pg_id')->constrained('pg')->comment('Le client, qui est débité');
            $table->foreignId('pris_par_pg_id')->constrained('pg')->comment('Qui a pris la commande');
            $table->unsignedTinyInteger('entite')->comment('Voir Entite : la base du buquage');
            $table->unsignedBigInteger('mouvement_id')->nullable()->comment('Le buquage dans le journal');
            $table->unsignedBigInteger('remboursement_id')->nullable()->comment('La contre-écriture, si annulée');
            $table->string('statut', 20)->default('a_faire')->index();
            $table->unsignedInteger('montant_centimes');
            $table->timestamp('prise_le');
            $table->timestamp('en_preparation_le')->nullable();
            $table->timestamp('prete_le')->nullable();
            $table->timestamp('retiree_le')->nullable();
            $table->timestamp('annulee_le')->nullable();
            $table->foreignId('annulee_par_pg_id')->nullable()->constrained('pg');
            $table->string('motif_annulation', 200)->nullable();
            $table->timestamps();

            $table->unique(['pians_id', 'jour', 'numero']);
            $table->index(['pians_id', 'statut']);
            $table->index(['pg_id', 'prise_le']);
        });

        Schema::create('commande_lignes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('commande_id')->constrained('commandes')->cascadeOnDelete();
            $table->unsignedBigInteger('produit_id')->nullable();
            $table->string('libelle')->comment('Le nom de la conso à la prise de commande');
            $table->unsignedSmallInteger('quantite');
            $table->unsignedInteger('prix_unitaire_centimes')->comment('Prix de la conso seule, sans les options');
            $table->json('options')->nullable()->comment('[{id, nom, supplement_centimes}] choisies pour cette ligne');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commande_lignes');
        Schema::dropIfExists('commandes');
        Schema::dropIfExists('commande_ruptures');
        Schema::dropIfExists('commande_options');
        Schema::dropIfExists('commande_services');
    }
};
