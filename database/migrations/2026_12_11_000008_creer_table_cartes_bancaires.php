<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Plusieurs cartes bleues pour l'asso : on peut en ajouter, et chaque prêt,
 * dépense et relevé est rattaché à une carte. Ce qui existe déjà passe sur
 * une carte « Carte de l'asso » créée ici.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cartes_bancaires', function (Blueprint $table) {
            $table->id();
            $table->string('nom', 60);
            $table->string('derniers_chiffres', 4)->nullable()->comment('Pour reconnaître la carte (les 4 derniers chiffres), jamais le numéro entier');
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        $defaut = DB::table('cartes_bancaires')->insertGetId(['nom' => 'Carte de l’asso', 'actif' => true, 'created_at' => now(), 'updated_at' => now()]);

        foreach (['prets_carte', 'depenses_cb', 'releves_bancaires', 'lignes_releve'] as $nom) {
            Schema::table($nom, function (Blueprint $table) {
                $table->foreignId('carte_id')->nullable()->constrained('cartes_bancaires');
            });
            DB::table($nom)->update(['carte_id' => $defaut]);
        }
    }

    public function down(): void
    {
        foreach (['prets_carte', 'depenses_cb', 'releves_bancaires', 'lignes_releve'] as $nom) {
            Schema::table($nom, fn (Blueprint $table) => $table->dropConstrainedForeignId('carte_id'));
        }
        Schema::dropIfExists('cartes_bancaires');
    }
};
