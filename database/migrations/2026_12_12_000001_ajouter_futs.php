<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fûts (étape 4) : un article de stock peut être un fût (avec son volume),
 * et une conso (pression, pinte) dit de quel fût elle sort. Chaque vente
 * retire son volume du fût en perce ; la percussion en sort un du stock.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('articles_stock', function (Blueprint $table) {
            $table->unsignedSmallInteger('fut_volume_cl')->nullable()->after('unite')->comment('Si l\'article est un fût : son volume en cl (30 L = 3000). Vide = pas un fût');
        });

        Schema::table('produits', function (Blueprint $table) {
            $table->foreignId('fut_article_id')->nullable()->after('groupe_prix_id')->constrained('articles_stock')->comment('Pression ou pinte : le fût dont elle sort (son volume est retiré du fût en perce)');
        });
    }

    public function down(): void
    {
        Schema::table('produits', function (Blueprint $table) {
            $table->dropConstrainedForeignId('fut_article_id');
        });
        Schema::table('articles_stock', function (Blueprint $table) {
            $table->dropColumn('fut_volume_cl');
        });
    }
};
