<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gestion des consos et stock complet (étape 6 bis, § 5 bis).
 *
 * - groupes de prix : les paliers du zapointe (« tout à 0,30 ») ;
 * - articles de stock : ce qu'on compte sur l'étagère (une bouteille, un fût,
 *   un paquet de chips). Une conso consomme N articles à chaque vente ;
 * - conditionnements : unité, pack de 6, caisse de 24, chacun son code-barres ;
 * - bons de réception et inventaires ;
 * - mouvements de stock : un journal qu'on ne modifie jamais, comme celui de
 *   l'argent. Le stock d'un article = la somme de ses mouvements.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('groupes_prix', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pians_id')->constrained('pians');
            $table->string('nom');
            $table->unsignedInteger('prix_centimes')->comment('Changer ce prix change celui de toutes les consos du groupe');
            $table->timestamps();
        });

        Schema::table('produits', function (Blueprint $table) {
            $table->foreignId('groupe_prix_id')->nullable()->after('groupe_id')->constrained('groupes_prix');
        });

        Schema::create('articles_stock', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pians_id')->constrained('pians')->comment('Le bar qui stocke cet article');
            $table->string('nom');
            $table->string('unite')->default('unité')->comment('Ce qu\'on compte : bouteille, fût, paquet…');
            $table->unsignedInteger('seuil_alerte')->default(0)->comment('En dessous (ou égal), l\'article va dans la liste de courses. 0 = pas d\'alerte');
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        Schema::create('conditionnements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pians_id')->constrained('pians');
            $table->foreignId('article_id')->constrained('articles_stock');
            $table->string('nom')->comment('Unité, pack de 6, caisse de 24…');
            $table->unsignedInteger('unites')->default(1)->comment('Nombre d\'articles dans ce conditionnement');
            $table->string('ean', 20)->nullable()->comment('Code-barres');
            $table->timestamps();

            $table->unique(['pians_id', 'ean']);
        });

        Schema::create('produit_articles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('produit_id')->constrained('produits');
            $table->foreignId('article_id')->constrained('articles_stock');
            $table->unsignedSmallInteger('quantite')->default(1)->comment('Articles consommés par conso vendue');

            $table->unique(['produit_id', 'article_id']);
        });

        Schema::create('bons_reception', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pians_id')->constrained('pians');
            $table->string('fournisseur')->nullable();
            $table->date('recu_le');
            $table->foreignId('auteur_pg_id')->constrained('pg');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('inventaires', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pians_id')->constrained('pians');
            $table->foreignId('auteur_pg_id')->constrained('pg');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('mouvements_stock', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pians_id')->constrained('pians');
            $table->foreignId('article_id')->constrained('articles_stock');
            $table->string('type', 20)->comment('reception, vente, retour_vente, inventaire, perte, annulation');
            $table->integer('quantite')->comment('En articles. Positif = entrée, négatif = sortie');
            $table->unsignedInteger('valeur_achat_centimes')->nullable()->comment('Réception : prix payé pour toute la ligne, pour le prix d\'achat moyen');
            $table->string('saisie', 10)->default('auto')->comment('scan, main ou auto');
            $table->foreignId('bon_id')->nullable()->constrained('bons_reception');
            $table->foreignId('inventaire_id')->nullable()->constrained('inventaires');
            $table->string('entite', 10)->nullable()->comment('Vente : l\'entité du buquage');
            $table->unsignedBigInteger('buquage_id')->nullable()->comment('Vente : le mouvement d\'argent (dans la base de l\'entité)');
            $table->foreignId('annule_mouvement_stock_id')->nullable()->unique()->constrained('mouvements_stock');
            $table->string('motif')->nullable();
            $table->foreignId('auteur_pg_id')->nullable()->constrained('pg');
            $table->timestamp('created_at')->nullable();

            $table->index(['article_id', 'type']);
            $table->unique(['entite', 'buquage_id', 'article_id', 'type'], 'mouvements_stock_vente_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mouvements_stock');
        Schema::dropIfExists('inventaires');
        Schema::dropIfExists('bons_reception');
        Schema::dropIfExists('produit_articles');
        Schema::dropIfExists('conditionnements');
        Schema::dropIfExists('articles_stock');
        Schema::table('produits', function (Blueprint $table) {
            $table->dropConstrainedForeignId('groupe_prix_id');
        });
        Schema::dropIfExists('groupes_prix');
    }
};
