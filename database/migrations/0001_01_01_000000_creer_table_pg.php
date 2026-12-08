<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Les PG : une ligne par personne. C'est aussi le compte de connexion à MyTBK.
 * (Dans l'ancien site, il y avait deux sortes de comptes : `users` pour les
 * bars et `pg` pour les personnes. Ici, il n'y a plus que des PG, et les
 * droits viennent des rôles.)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pg', function (Blueprint $table) {
            $table->id();
            $table->string('prenom');
            $table->string('nom');
            $table->string('buque')->nullable();
            $table->string('fams')->nullable()->comment("Numéro de fam's, par exemple 92 ou 12-45");
            $table->string('promo')->nullable()->comment('Par exemple 225');
            $table->string('tbk')->nullable()->comment('Tabagn\'s, par exemple Cl');
            $table->string('email')->unique();
            $table->string('password')->nullable()->comment('Vide tant que le PG n\'a pas défini son mot de passe');
            $table->string('etat', 20)->default('actif')->index()->comment('actif, bloque, desactive, archive : voir EtatCompte');
            $table->string('motif_etat')->nullable();
            $table->date('expire_le')->nullable()->index()->comment('Comptes temporaires : désactivés automatiquement à cette date');
            $table->boolean('avec_alcool')->default(true)->comment('Droit à l\'alcool, § 2.6');
            $table->string('pin_hmac', 64)->nullable()->unique()->comment('Empreinte HMAC du PIN serveur, jamais le PIN lui-même');
            $table->timestamp('pin_genere_le')->nullable();
            $table->unsignedBigInteger('ancien_id')->nullable()->unique()->comment('Identifiant dans l\'ancienne base, pour la migration');
            $table->timestamp('derniere_connexion_le')->nullable();
            $table->rememberToken();
            $table->timestamps();

            $table->index(['buque', 'fams']);
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index()->comment('Identifiant du PG (nom imposé par Laravel)');
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('pg');
    }
};
