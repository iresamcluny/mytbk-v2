<?php

use App\Domaines\Annuaire\BlocageNegatss;
use App\Domaines\Argent\Entite;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Le ZK devient propre à chaque compte (Asso, MP) : ce n'est plus un état du
 * PG (« bloque »), mais deux colonnes et leur motif.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pg', function (Blueprint $table) {
            $table->boolean('zk_asso')->default(false)->index()->after('motif_etat')->comment('Compte Asso bloqué : plus aucun débit au comptoir');
            $table->string('motif_zk_asso')->nullable()->after('zk_asso');
            $table->boolean('zk_mp')->default(false)->index()->after('motif_zk_asso')->comment('Compte MP bloqué : plus aucun débit au comptoir');
            $table->string('motif_zk_mp')->nullable()->after('zk_mp');
        });

        $this->reprendreLesBlocages();
    }

    /**
     * Un blocage posé à la main valait pour les deux comptes : il reste sur les
     * deux. Un blocage automatique (negat'ss) ne reste que sur les comptes en
     * négatif : l'autre serait débloqué cinq minutes plus tard.
     */
    public function reprendreLesBlocages(): void
    {
        $bloques = DB::table('pg')->where('etat', 'bloque')->get(['id', 'motif_etat']);

        foreach ($bloques as $pg) {
            $nouveau = ['etat' => 'actif', 'motif_etat' => null];

            foreach (Entite::cases() as $entite) {
                $garde = $pg->motif_etat !== BlocageNegatss::MOTIF
                    || DB::connection($entite->connexion())->table('soldes')->where('pg_id', $pg->id)->where('solde_centimes', '<', 0)->exists();
                $nouveau[$entite->colonneZk()] = $garde;
                $nouveau[$entite->colonneMotifZk()] = $garde ? $pg->motif_etat : null;
            }

            DB::table('pg')->where('id', $pg->id)->update($nouveau);
        }
    }

    public function down(): void
    {
        DB::table('pg')->where('etat', 'actif')->where(fn ($q) => $q->where('zk_asso', true)->orWhere('zk_mp', true))
            ->update(['etat' => 'bloque', 'motif_etat' => DB::raw('coalesce(motif_zk_asso, motif_zk_mp)')]);

        Schema::table('pg', fn (Blueprint $table) => $table->dropColumn(['zk_asso', 'motif_zk_asso', 'zk_mp', 'motif_zk_mp']));
    }
};
