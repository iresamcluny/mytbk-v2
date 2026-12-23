<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * E-boutique d'un pian's (celle du C-vis) : un catalogue (nom, prix, image,
 * stock), des commandes payées tout de suite par un buquage, livrées plus
 * tard (date estimée et lieu indiqués par le C-vis).
 *
 * L'argent n'est jamais ici : une commande a un buquage dans le journal de
 * son entité. On ne garde que son numéro, sans clé étrangère (autre base).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pians', function (Blueprint $table) {
            $table->boolean('boutique')->default(false)->comment('Ce pian\'s tient une e-boutique (les PG commandent, le pian\'s livre)');
        });
        DB::table('pians')->where('slug', 'c-vis')->update(['boutique' => true]);

        Schema::create('boutique_articles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pians_id')->constrained('pians');
            $table->string('nom', 80);
            $table->unsignedInteger('prix_centimes');
            $table->unsignedInteger('stock')->default(0)->comment('À 0, l\'article disparaît pour les acheteurs');
            $table->string('image')->nullable()->comment('Chemin du fichier nettoyé, hors du dossier public');
            $table->boolean('actif')->default(true)->comment('Masqué = plus proposé. Jamais supprimé : les commandes le citent');
            $table->unsignedSmallInteger('ordre')->default(0);
            $table->timestamps();

            $table->index(['pians_id', 'actif']);
        });

        Schema::create('boutique_commandes', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique()->comment('Anti double envoi : le même est repris pour le buquage');
            $table->foreignId('pians_id')->constrained('pians');
            $table->foreignId('pg_id')->constrained('pg')->comment('L\'acheteur, qui est débité');
            $table->unsignedTinyInteger('entite')->comment('Voir Entite : la base du buquage');
            $table->unsignedBigInteger('mouvement_id')->nullable();
            $table->unsignedBigInteger('remboursement_id')->nullable();
            $table->string('statut', 20)->default('a_traiter')->index();
            $table->unsignedInteger('montant_centimes');
            $table->date('livraison_estimee_le')->nullable()->comment('Indiquée par le pian\'s');
            $table->string('lieu_livraison', 120)->nullable()->comment('Indiqué par le pian\'s');
            $table->timestamp('passee_le');
            $table->timestamp('livree_le')->nullable();
            $table->timestamp('annulee_le')->nullable();
            $table->foreignId('annulee_par_pg_id')->nullable()->constrained('pg');
            $table->string('motif_annulation', 200)->nullable();
            $table->timestamps();

            $table->index(['pians_id', 'statut']);
            $table->index(['pg_id', 'passee_le']);
        });

        Schema::create('boutique_lignes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('commande_id')->constrained('boutique_commandes')->cascadeOnDelete();
            $table->unsignedBigInteger('article_id')->nullable();
            $table->string('libelle')->comment('Le nom de l\'article à la commande');
            $table->unsignedSmallInteger('quantite');
            $table->unsignedInteger('prix_unitaire_centimes');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('boutique_lignes');
        Schema::dropIfExists('boutique_commandes');
        Schema::dropIfExists('boutique_articles');
        Schema::table('pians', fn (Blueprint $table) => $table->dropColumn('boutique'));
    }
};
