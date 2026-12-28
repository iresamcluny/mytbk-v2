<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sondages : réponse en texte, nombre ou date, « Autre » à préciser, et
 * réponse facultative. Un bulletin porte un choix OU un texte ; comme avant,
 * le bulletin d'un vote anonyme n'a aucun lien avec le PG.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sondages', function (Blueprint $table) {
            $table->string('format', 12)->default('choix')->comment('choix, texte, paragraphe, nombre ou date');
            $table->boolean('autre_possible')->default(false)->comment('« Autre » à préciser en plus des choix');
            $table->boolean('facultatif')->default(false)->comment('On peut voter sans répondre');
        });

        Schema::table('sondage_bulletins', function (Blueprint $table) {
            $table->unsignedBigInteger('choix_id')->nullable()->change();
            $table->text('texte')->nullable()->comment('Réponse libre : effacée à la purge et, si le vote est public, à l\'anonymisation');
        });
    }

    public function down(): void
    {
        Schema::table('sondage_bulletins', fn (Blueprint $table) => $table->dropColumn('texte'));
        Schema::table('sondages', fn (Blueprint $table) => $table->dropColumn(['format', 'autre_possible', 'facultatif']));
    }
};
