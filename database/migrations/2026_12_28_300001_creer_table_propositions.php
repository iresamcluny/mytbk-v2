<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('propositions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pg_id')->constrained('pg');
            $table->foreignId('role_id')->nullable()->comment('Rôle destinataire ; vide = iresam')->constrained('roles')->nullOnDelete();
            $table->text('texte');
            $table->text('reponse')->nullable();
            $table->timestamp('traitee_le')->nullable();
            $table->foreignId('traitee_par_pg_id')->nullable()->constrained('pg')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('propositions');
    }
};
