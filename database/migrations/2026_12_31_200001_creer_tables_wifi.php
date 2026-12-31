<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * « Mon Wi-Fi » : le lien entre un PG et son compte Wi-Fi IRESAM, et les noms
 * qu'il donne à ses appareils. Rien d'autre n'est gardé : l'état de l'accès et
 * les connexions sont relus sur le serveur RADIUS à chaque visite.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wifi_comptes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pg_id')->unique()->constrained('pg');
            $table->string('identifiant', 253)->unique();
            $table->timestamps();
        });

        Schema::create('wifi_appareils', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pg_id')->constrained('pg');
            $table->char('empreinte', 64)->comment('Empreinte de l\'adresse MAC, jamais l\'adresse');
            $table->string('nom', 40);
            $table->timestamps();
            $table->unique(['pg_id', 'empreinte']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wifi_appareils');
        Schema::dropIfExists('wifi_comptes');
    }
};
