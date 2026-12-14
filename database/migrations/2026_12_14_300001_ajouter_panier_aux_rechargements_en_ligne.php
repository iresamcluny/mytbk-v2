<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Payer une conso par QR code sans avoir de compte : le paiement HelloAsso
 * crédite le « client de passage » (un compte technique), puis la caisse
 * buque aussitôt le panier gardé ici. Le compte de passage revient à zéro.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rechargements_en_ligne', function (Blueprint $table) {
            $table->json('panier')->nullable()->after('montant_centimes')->comment('Origine « passage » : les consos à buquer une fois payé, [{id, qte}]');
            $table->unsignedBigInteger('buquage_id')->nullable()->unique()->after('mouvement_id')->comment('Origine « passage » : le buquage au journal Asso (pas de clé étrangère : autre domaine)');
        });
    }

    public function down(): void
    {
        Schema::table('rechargements_en_ligne', function (Blueprint $table) {
            $table->dropUnique(['buquage_id']);
            $table->dropColumn(['panier', 'buquage_id']);
        });
    }
};
