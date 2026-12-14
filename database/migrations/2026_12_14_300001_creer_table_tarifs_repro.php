<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tarifs_repro', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pians_id')->constrained('pians')->cascadeOnDelete();
            $table->string('cle', 40)->comment('format-couleur-faces, ou option-<nom>');
            $table->unsignedInteger('prix_centimes')->default(0)->comment('0 = pas vendu');
            $table->foreignId('produit_id')->nullable()->constrained('produits')->nullOnDelete();
            $table->timestamps();

            $table->unique(['pians_id', 'cle']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tarifs_repro');
    }
};
