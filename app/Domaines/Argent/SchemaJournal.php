<?php

namespace App\Domaines\Argent;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Schéma des tables du journal comptable, identique pour les deux entités
 * (chacune dans sa base). Utilisé par les deux migrations du journal.
 *
 * Pas de clé étrangère vers `pg` : pour l'entité MP, `pg` est dans une autre
 * base. Les deux entités sont donc traitées de la même façon, et la cohérence
 * est vérifiée par la commande mytbk:verifier-soldes et par les tests.
 */
class SchemaJournal
{
    public static function creer(?string $connexion): void
    {
        $schema = Schema::connection($connexion);

        // Le journal : une ligne par mouvement d'argent, jamais modifiée ni effacée.
        $schema->create('mouvements', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique()->comment('Identifiant créé par l\'appelant (caisse…) : un double envoi n\'est jamais enregistré deux fois');
            $table->unsignedTinyInteger('entite');
            $table->unsignedBigInteger('pg_id')->index()->comment('Le PG dont le compte bouge');
            $table->string('type', 30)->index()->comment('Voir TypeMouvement');
            $table->bigInteger('montant_centimes')->comment('Négatif = débit, positif = crédit. Toujours en centimes entiers');
            $table->unsignedBigInteger('operateur_pg_id')->nullable()->index()->comment('Qui a saisi (serveur, trésorier…). Vide = système ou prestataire');
            $table->string('canal', 20)->comment('Voir Canal');
            $table->unsignedBigInteger('pians_id')->nullable()->index()->comment('Bar ou service bénéficiaire');
            $table->unsignedBigInteger('caisse_id')->nullable()->comment('Poste de caisse');
            $table->string('motif')->nullable();
            $table->unsignedBigInteger('annule_mouvement_id')->nullable()->unique()->comment('Contre-écriture de ce mouvement. Unique : une annulation ne compte qu\'une fois');
            $table->uuid('lien_uuid')->nullable()->index()->comment('Relie deux mouvements (envoi entre PG, transfert)');
            $table->unsignedBigInteger('lot_id')->nullable()->index()->comment('Import CSV d\'origine');
            $table->dateTime('effectue_le', 3)->comment('Heure de l\'opération (heure de la caisse, pour un buquage hors ligne)');
            $table->dateTime('enregistre_le', 3)->comment('Heure de réception par le serveur');

            $table->index(['pg_id', 'enregistre_le']);
        });

        // Solde de chaque PG, gardé en cache. Toujours recalculable : c'est
        // la somme de ses mouvements. Une ligne = le PG a un compte dans cette entité.
        $schema->create('soldes', function (Blueprint $table) {
            $table->unsignedBigInteger('pg_id')->primary();
            $table->bigInteger('solde_centimes')->default(0);
            $table->timestamp('ouvert_le')->useCurrent();
            $table->timestamp('modifie_le')->nullable();
        });
    }

    /**
     * Mode absence : le PG bloque lui-même les débits de ce compte, jusqu'à ce
     * qu'il les débloque à la main. Vide = débits possibles.
     */
    public static function ajouterModeAbsence(?string $connexion): void
    {
        Schema::connection($connexion)->table('soldes', function (Blueprint $table) {
            $table->timestamp('absence_depuis')->nullable()->after('solde_centimes')
                ->comment('Mode absence : débits bloqués par le PG lui-même depuis cette date. Vide = débits possibles');
        });
    }

    public static function retirerModeAbsence(?string $connexion): void
    {
        Schema::connection($connexion)->table('soldes', function (Blueprint $table) {
            $table->dropColumn('absence_depuis');
        });
    }

    public static function supprimer(?string $connexion): void
    {
        Schema::connection($connexion)->dropIfExists('soldes');
        Schema::connection($connexion)->dropIfExists('mouvements');
    }
}
