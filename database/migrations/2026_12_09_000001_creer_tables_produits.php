<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Consos de chaque bar et leurs groupes de tuiles (§ 5 bis).
 *
 * Ce qu'il faut à la caisse pour buquer. Le stock, les groupes de prix et
 * l'écran de gestion des consos viendront avec l'étape 6 bis.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('groupes_produits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pians_id')->constrained('pians');
            $table->foreignId('parent_id')->nullable()->constrained('groupes_produits')->comment('Deux niveaux au plus : Bières, puis Blondes, Blanches…');
            $table->string('nom');
            $table->unsignedSmallInteger('ordre')->default(0);
            $table->timestamps();
        });

        Schema::create('produits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pians_id')->constrained('pians')->comment('Le bar qui vend cette conso');
            $table->foreignId('groupe_id')->nullable()->constrained('groupes_produits');
            $table->string('nom');
            $table->unsignedInteger('prix_centimes')->comment('Prix de vente actuel, en centimes. Le prix au moment de la vente est recopié dans buquage_lignes');
            $table->unsignedSmallInteger('degre_dixiemes')->default(0)->comment('Degré d\'alcool en dixièmes : 50 = 5,0 %. 0 = sans alcool');
            $table->unsignedSmallInteger('volume_cl')->nullable();
            $table->string('mots_cles')->nullable()->comment('Pour la recherche par lettres');
            $table->string('couleur', 7)->nullable()->comment('Couleur de la tuile (#rrggbb), par exemple celle du fût');
            $table->string('touche', 3)->nullable()->comment('Raccourci clavier de la caisse : F1 à F12');
            $table->boolean('favori')->default(false)->comment('Affiché en tête de la caisse');
            $table->boolean('actif')->default(true)->comment('Masqué = plus proposé en caisse. On ne supprime jamais une conso vendue');
            $table->unsignedSmallInteger('ordre')->default(0);
            $table->timestamps();

            $table->unique(['pians_id', 'touche']);
            $table->index(['pians_id', 'actif']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('produits');
        Schema::dropIfExists('groupes_produits');
    }
};
