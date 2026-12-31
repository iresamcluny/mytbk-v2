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

    /**
     * Détail d'un buquage (§ 3.1) : une ligne par conso, avec le prix au
     * moment de la vente. Le mouvement garde le total ; la somme des lignes
     * est toujours égale au montant débité (vérifié par Journal).
     *
     * Le nom de la conso est recopié : il reste lisible même si la conso est
     * renommée, et même dans la base MP qui ne voit pas la table `produits`.
     */
    public static function ajouterLignesDeBuquage(?string $connexion): void
    {
        Schema::connection($connexion)->create('buquage_lignes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('mouvement_id')->index()->comment('Le buquage (mouvement de type conso)');
            $table->unsignedBigInteger('produit_id')->nullable()->index()->comment('Conso vendue (table produits de la base principale)');
            $table->string('libelle')->comment('Nom de la conso au moment de la vente');
            $table->unsignedSmallInteger('quantite');
            $table->unsignedInteger('prix_unitaire_centimes')->comment('Prix au moment de la vente');
            $table->unsignedSmallInteger('degre_dixiemes')->default(0)->comment('Degré au moment de la vente, pour l\'alcoolémie et les stats');
            $table->unsignedSmallInteger('volume_cl')->nullable();
        });
    }

    public static function retirerLignesDeBuquage(?string $connexion): void
    {
        Schema::connection($connexion)->dropIfExists('buquage_lignes');
    }

    /**
     * Envois entre PG (§ 3.9) : une ligne par envoi, dans la base de l'entité,
     * à côté des deux mouvements liés (débit de l'expéditeur, crédit du
     * destinataire). Écrite dans la même transaction que les mouvements.
     * Le motif est un texte libre : il est effacé à l'anonymisation (les
     * mouvements, eux, ne nomment personne).
     */
    public static function ajouterEnvois(?string $connexion): void
    {
        Schema::connection($connexion)->create('envois', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique()->comment('Identifiant de l\'opération : un double envoi n\'est enregistré qu\'une fois. Aussi le lien_uuid des deux mouvements');
            $table->unsignedTinyInteger('entite');
            $table->unsignedBigInteger('expediteur_pg_id')->index();
            $table->unsignedBigInteger('destinataire_pg_id')->index();
            $table->unsignedBigInteger('montant_centimes')->comment('Toujours positif');
            $table->string('motif', 100)->nullable()->comment('Facultatif, écrit par l\'expéditeur');
            $table->unsignedBigInteger('debit_mouvement_id')->unique();
            $table->unsignedBigInteger('credit_mouvement_id')->unique();
            $table->boolean('a_verifier')->default(false)->comment('Recharge du même montant juste avant l\'envoi (§ 3.10, sécurité)');
            $table->dateTime('annule_le', 3)->nullable()->comment('Annulé par le trésorier, en contre-écriture');
            $table->unsignedBigInteger('annule_par_pg_id')->nullable();
            $table->string('motif_annulation')->nullable();
            $table->dateTime('cree_le', 3);
        });
    }

    /** Un PG concerné par un envoi le signale au trésorier (il ne peut pas l'annuler lui-même). */
    public static function ajouterSignalementDesEnvois(?string $connexion): void
    {
        Schema::connection($connexion)->table('envois', function (Blueprint $table) {
            $table->dateTime('signale_le', 3)->nullable();
            $table->unsignedBigInteger('signale_par_pg_id')->nullable();
            $table->string('motif_signalement')->nullable();
            $table->dateTime('signalement_classe_le', 3)->nullable()->comment('Lu par le trésorier, sans annuler');
        });
    }

    public static function retirerSignalementDesEnvois(?string $connexion): void
    {
        Schema::connection($connexion)->table('envois', function (Blueprint $table) {
            $table->dropColumn(['signale_le', 'signale_par_pg_id', 'motif_signalement', 'signalement_classe_le']);
        });
    }

    /**
     * Les écrans d'un bar (caisse, stats, suivi, exports) lisent « ce bar, depuis
     * telle date » ou « toute l'entité, sur telle période ». Sans ces index, la base
     * relit tout l'historique à chaque fois, de plus en plus long d'année en année.
     */
    public static function ajouterIndexDeDate(?string $connexion): void
    {
        Schema::connection($connexion)->table('mouvements', function (Blueprint $table) {
            $table->index(['pians_id', 'enregistre_le']);
            $table->index(['pians_id', 'effectue_le']);
            $table->index('effectue_le');
        });
    }

    public static function retirerIndexDeDate(?string $connexion): void
    {
        Schema::connection($connexion)->table('mouvements', function (Blueprint $table) {
            $table->dropIndex(['pians_id', 'enregistre_le']);
            $table->dropIndex(['pians_id', 'effectue_le']);
            $table->dropIndex(['effectue_le']);
        });
    }

    public static function retirerEnvois(?string $connexion): void
    {
        Schema::connection($connexion)->dropIfExists('envois');
    }

    public static function supprimer(?string $connexion): void
    {
        Schema::connection($connexion)->dropIfExists('envois');
        Schema::connection($connexion)->dropIfExists('buquage_lignes');
        Schema::connection($connexion)->dropIfExists('soldes');
        Schema::connection($connexion)->dropIfExists('mouvements');
    }

    /**
     * Les buquages de l'ancien Buqueur, gardés pour l'historique et les totaux
     * consommés. Ce n'est PAS le journal : les soldes viennent du « report à
     * nouveau » repris à la bascule, ces lignes ne les changent jamais.
     */
    public static function ajouterAnciensBuquages(?string $connexion): void
    {
        Schema::connection($connexion)->create('anciens_buquages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pg_id');
            $table->unsignedBigInteger('pians_id')->nullable();
            // Numéro de la ligne dans l'ancienne base : une ligne ne se reprend qu'une fois.
            $table->unsignedBigInteger('ancien_id')->unique();
            // Négatif = débit du PG, positif = appro. 0 pour une ligne annulée.
            $table->bigInteger('montant_centimes');
            $table->unsignedBigInteger('volume_ml')->default(0);
            $table->text('description')->nullable();
            $table->boolean('annule')->default(false);
            $table->dateTime('effectue_le');

            $table->index(['pg_id', 'effectue_le']);
        });
    }

    public static function retirerAnciensBuquages(?string $connexion): void
    {
        Schema::connection($connexion)->dropIfExists('anciens_buquages');
    }
}
