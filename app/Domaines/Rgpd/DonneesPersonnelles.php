<?php

namespace App\Domaines\Rgpd;

use App\Domaines\Amphis\DepotsPdf;
use App\Domaines\Amphis\ReservationAmphi;
use App\Domaines\Annonces\Annonces;
use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Groupe;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\AncienBuquage;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\EnvoiEntrePg;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\Montant;
use App\Domaines\Biaude\Apparences;
use App\Domaines\Biaude\PartagesBiaude;
use App\Domaines\Boutique\BoutiqueCommande;
use App\Domaines\Caisse\VenteHorsLigne;
use App\Domaines\Commandes\Commande;
use App\Domaines\Contestations\Contestation;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Historique\Historique;
use App\Domaines\Propositions\Proposition;
use App\Domaines\Rechargement\RechargementEnLigne;
use App\Domaines\Sondages\Sondages;
use App\Domaines\Wifi\Wifi;
use Illuminate\Support\Facades\DB;

/**
 * Droits du PG sur ses données (§ 2.7) : demande d'effacement, et
 * anonymisation du compte par un admin iresam.
 *
 * On ne supprime jamais un compte qui a de l'historique : l'argent doit
 * rester traçable (§ 2.5). « Effacer » un PG veut donc dire ANONYMISER son
 * compte : son identité (prénom, nom, mail, buque, fam's, prom's, tabagn's)
 * disparaît, ses mouvements restent dans la comptabilité, rattachés à un
 * numéro de compte qui ne renvoie plus à personne.
 *
 * L'anonymisation n'est jamais automatique (choix d'Adrien, 11/12/2026) :
 * un admin iresam la lance, sur demande du PG ou à la passation pour les
 * comptes partis.
 *
 * Les droits (qui peut anonymiser) sont vérifiés par l'appelant.
 */
class DonneesPersonnelles
{
    public function __construct(private Journal $journal) {}

    // --- Demande du PG --------------------------------------------------------

    public function demanderEffacement(Pg $pg): DemandeEffacement
    {
        $enAttente = $this->demandeEnAttente($pg);
        if ($enAttente) {
            return $enAttente;
        }

        $demande = DemandeEffacement::create(['pg_id' => $pg->id, 'demandee_le' => now()]);
        Historique::noter('rgpd.effacement_demande', $pg, [], $pg->id);

        return $demande;
    }

    /** Le PG change d'avis, tant que la demande n'est pas traitée. */
    public function retirerDemande(Pg $pg): void
    {
        $demande = $this->demandeEnAttente($pg);
        if (! $demande) {
            return;
        }

        $demande->update(['retiree_le' => now()]);
        Historique::noter('rgpd.effacement_retire', $pg, [], $pg->id);
    }

    public function demandeEnAttente(Pg $pg): ?DemandeEffacement
    {
        return DemandeEffacement::query()->enAttente()->where('pg_id', $pg->id)->latest('id')->first();
    }

    /** Refus motivé (par exemple : solde à régler), montré au PG dans « Mes données ». */
    public function refuserDemande(DemandeEffacement $demande, string $reponse, int $auteurPgId): void
    {
        $demande->update([
            'traitee_le' => now(),
            'traitee_par_pg_id' => $auteurPgId,
            'decision' => 'refuse',
            'reponse' => $reponse,
        ]);

        Historique::noter('rgpd.effacement_refuse', $demande->pg, ['reponse' => $reponse], $auteurPgId);
    }

    // --- Anonymisation (admin iresam) ------------------------------------------

    /**
     * Ce qui empêche d'anonymiser ce compte, ou null si c'est possible.
     * Un solde non nul doit d'abord être remboursé ou réglé : sinon on ne
     * saurait plus à qui le rendre ou qui le doit.
     */
    public function empechement(Pg $pg): ?string
    {
        if ($pg->anonymise_le) {
            return 'Ce compte est déjà anonymisé.';
        }

        foreach (Entite::cases() as $entite) {
            $solde = $this->journal->solde($entite, $pg->id);
            if ($solde) {
                return "Le solde {$entite->libelle()} n’est pas à zéro (".Montant::formater($solde).') : il faut d’abord le rembourser ou le régler.';
            }
        }

        if (MembreRole::query()->where('pg_id', $pg->id)->exists()) {
            return 'Ce PG fait encore partie d’un rôle : retire-le d’abord de ses rôles.';
        }

        return null;
    }

    /**
     * Efface l'identité du PG. Irréversible.
     *
     * @throws EffacementRefuse
     */
    public function anonymiser(Pg $pg, int $auteurPgId): void
    {
        $raison = $this->empechement($pg);
        if ($raison) {
            throw new EffacementRefuse($raison);
        }

        DB::transaction(function () use ($pg, $auteurPgId) {
            $email = $pg->email;

            $pg->forceFill([
                'prenom' => null,
                'nom' => null,
                'buque' => null,
                'fams' => null,
                'promo' => null,
                'tbk' => null,
                'email' => null,
                'identifiant' => null,
                'telephone' => null,
                'telephone_masque' => false,
                'notifications_mail' => false,
                'notifications_coupees' => null,
                'notifications_buquage' => false,
                'accueil_raccourcis' => null,
                'accueil_blocs_caches' => null,
                'accueil_disposition' => null,
                'password' => null,
                'remember_token' => null,
                'pin_hmac' => null,
                'pin_longueur' => null,
                'pin_genere_le' => null,
                'motif_etat' => null,
                'zk_asso' => false,
                'motif_zk_asso' => null,
                'zk_mp' => false,
                'motif_zk_mp' => null,
                'expire_le' => null,
                'sans_alcool_jusqu_au' => null,
                'poids_kg' => null,
                'sexe' => null,
                'profil_alcool_modifie_le' => null,
                'personne_confiance_id' => null,
                'sans_alcool_impose_par_id' => null,
                'ancien_id' => null,
                'derniere_connexion_le' => null,
                'etat' => EtatCompte::Archive,
                'anonymise_le' => now(),
            ])->save();

            // Les autres PG qui l'avaient pour personne de confiance ou pour auteur d'une imposition ne le désignent plus.
            Pg::query()->where('personne_confiance_id', $pg->id)->update(['personne_confiance_id' => null]);
            Pg::query()->where('sans_alcool_impose_par_id', $pg->id)->update(['sans_alcool_impose_par_id' => null]);

            // Le motif d'une contestation est un texte libre : il peut nommer quelqu'un. Le montant et la réponse du trésorier restent.
            Contestation::query()->where('demandeur_pg_id', $pg->id)->update(['motif' => 'Effacé (compte anonymisé)']);

            // Propositions d'amélioration : textes libres.
            Proposition::query()->where('pg_id', $pg->id)->update(['texte' => 'Effacé (compte anonymisé)', 'reponse' => null]);

            // Ventes hors ligne : la note de classement est un texte libre. Les consos et le montant restent.
            VenteHorsLigne::query()->where(fn ($q) => $q->where('pg_id', $pg->id)->orWhere('traitee_par_pg_id', $pg->id))
                ->whereNotNull('note')->update(['note' => 'Effacé (compte anonymisé)']);

            // Le motif d'une annulation de commande est aussi un texte libre. Le ticket, les lignes et le montant restent.
            Commande::query()->where(fn ($q) => $q->where('pg_id', $pg->id)->orWhere('annulee_par_pg_id', $pg->id))
                ->whereNotNull('motif_annulation')->update(['motif_annulation' => 'Effacé (compte anonymisé)']);
            // E-boutique : le motif d'une annulation est un texte libre. Les articles, le montant et le buquage restent.
            BoutiqueCommande::query()->where(fn ($q) => $q->where('pg_id', $pg->id)->orWhere('annulee_par_pg_id', $pg->id))
                ->whereNotNull('motif_annulation')->update(['motif_annulation' => 'Effacé (compte anonymisé)']);
            // Envois entre PG : le motif (et celui d'une annulation) est un texte libre. Le montant et les deux mouvements restent.
            foreach (Entite::cases() as $entite) {
                EnvoiEntrePg::de($entite)->where(fn ($q) => $q->where('expediteur_pg_id', $pg->id)->orWhere('destinataire_pg_id', $pg->id))
                    ->update(['motif' => null, 'motif_annulation' => null, 'motif_signalement' => null]);
                // Historique de l'ancien Buqueur : la description est un texte libre. Montants et volumes restent.
                AncienBuquage::de($entite)->where('pg_id', $pg->id)->update(['description' => null]);
            }
            // Rechargements en ligne : le montant et la commande HelloAsso restent (pièce comptable), plus le lien de paiement.
            RechargementEnLigne::query()->where('pg_id', $pg->id)->update(['lien_paiement' => null]);
            // Sondages : plus de trace de qui a voté, ni de lien avec ses bulletins publics.
            app(Sondages::class)->oublier($pg);
            // Annonces : plus de trace de ce qu'il a lu (les annonces qu'il a écrites restent, sans son nom).
            app(Annonces::class)->oublier($pg);
            // Biaude en 3D : ses « j'aime », puis ses apparences et les copies qu'il montrait (réglages et images) sont effacés.
            app(PartagesBiaude::class)->oublier($pg);
            app(Apparences::class)->oublier($pg);

            // Réservations d'amphi : le titre et la description sont des textes libres, et les PDF sont des fichiers à lui.
            // Le créneau reste (le calendrier ne montre plus qu'une réservation sans nom).
            ReservationAmphi::query()->where('pg_id', $pg->id)->get()->each(function (ReservationAmphi $r) {
                app(DepotsPdf::class)->effacer($r);
                $r->update(['titre' => 'Effacé (compte anonymisé)', 'description' => null, 'motif' => null]);
            });

            // Mon Wi-Fi : le lien avec le compte Wi-Fi et les noms d'appareils. Le compte Wi-Fi lui-même n'est pas à nous.
            app(Wifi::class)->oublier($pg);

            $pg->groupes()->detach();
            DB::table('sessions')->where('user_id', $pg->id)->delete();
            DB::table('notifications')->where('notifiable_id', $pg->id)->delete();
            $pg->pushSubscriptions()->delete();
            DB::table('changements_email')->where('pg_id', $pg->id)->delete();
            if ($email) {
                DB::table('password_reset_tokens')->where('email', $email)->delete();
            }

            // Les adresses IP de ses propres actions : seule écriture permise
            // dans l'historique, comme pour la purge (voir PurgeDonnees).
            DB::table('historique')->where('auteur_pg_id', $pg->id)->update(['ip' => null]);

            DemandeEffacement::query()->enAttente()->where('pg_id', $pg->id)->update([
                'traitee_le' => now(),
                'traitee_par_pg_id' => $auteurPgId,
                'decision' => 'anonymise',
            ]);

            // Aucune donnée d'identité dans cette ligne : elle doit rester vraie après l'effacement.
            Historique::noter('rgpd.compte_anonymise', $pg, [], $auteurPgId);
        });
    }

    /**
     * Anonymise les comptes d'un groupe (une promo qui part, les invités d'un
     * gala…) qui peuvent l'être. Les comptes encore actifs, avec un solde ou
     * dans un rôle sont laissés de côté et comptés.
     *
     * @return array{anonymises: int, laisses: int}
     */
    public function anonymiserGroupe(Groupe $groupe, int $auteurPgId): array
    {
        $anonymises = 0;
        $laisses = 0;

        foreach ($groupe->membres()->get() as $pg) {
            if ($pg->etat === EtatCompte::Actif || $this->empechement($pg)) {
                $laisses++;

                continue;
            }
            $this->anonymiser($pg, $auteurPgId);
            $anonymises++;
        }

        Historique::noter('groupe.anonymise', $groupe, ['comptes' => $anonymises, 'laisses' => $laisses], $auteurPgId);

        return ['anonymises' => $anonymises, 'laisses' => $laisses];
    }
}
