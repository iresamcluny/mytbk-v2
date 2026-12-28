<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Une vente écrit une ligne de stock par article : la table grossit vite.
 * L'état du stock (somme par article) et les écarts d'inventaire (un bar entre
 * deux dates) se lisent maintenant par index. Aucun résultat ne change.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mouvements_stock', function (Blueprint $table) {
            $table->index(['pians_id', 'article_id', 'quantite']);
            $table->index(['pians_id', 'created_at']);
        });
    }

    public function down(): void
    {
        // MariaDB remplace en silence l'index de la clé étrangère par les nôtres :
        // on le remet avant de les retirer, sinon elle refuse.
        if (! Schema::hasIndex('mouvements_stock', ['pians_id'])) {
            Schema::table('mouvements_stock', fn (Blueprint $table) => $table->index('pians_id'));
        }

        Schema::table('mouvements_stock', function (Blueprint $table) {
            $table->dropIndex(['pians_id', 'article_id', 'quantite']);
            $table->dropIndex(['pians_id', 'created_at']);
        });
    }
};
