<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * La première migration de l'e-boutique n'activait que le pian's de slug
 * « c-vis ». Sur un site dont le C-vis a un autre nom écrit (« C-VIS »,
 * « CVIS », « C vis »), rien n'était activé et personne n'entrait. Ici : si
 * aucun pian's ne tient l'e-boutique, on active celui qui s'appelle C-vis,
 * sous toutes ses écritures. Sinon on ne touche à rien (l'admin a choisi).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('pians')->where('boutique', true)->exists()) {
            return;
        }

        $cvis = DB::table('pians')
            ->whereRaw("REPLACE(REPLACE(REPLACE(LOWER(nom), '-', ''), ' ', ''), '_', '') = 'cvis'")
            ->orderBy('id')
            ->first();

        if ($cvis) {
            DB::table('pians')->where('id', $cvis->id)->update(['boutique' => true]);
        }
    }

    public function down(): void {}
};
