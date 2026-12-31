<?php

namespace App\Domaines\Rgpd;

use App\Domaines\Amphis\ReservationAmphi;
use App\Domaines\Annonces\Annonces;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\AncienBuquage;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\EnvoiEntrePg;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Argent\Solde;
use App\Domaines\Biaude\Apparences;
use App\Domaines\Biaude\PartagesBiaude;
use App\Domaines\Boutique\BoutiqueCommande;
use App\Domaines\Caisse\VenteHorsLigne;
use App\Domaines\CarteBleue\DepenseCb;
use App\Domaines\CarteBleue\PretCarte;
use App\Domaines\Commandes\Commande;
use App\Domaines\Contestations\Contestation;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Historique\Historique;
use App\Domaines\Pians\Pians;
use App\Domaines\Propositions\Proposition;
use App\Domaines\Rechargement\RechargementEnLigne;
use App\Domaines\Sondages\Sondages;
use App\Domaines\Wifi\Wifi;
use Illuminate\Support\Facades\DB;

/**
 * Tout ce que MyTBK garde sur un PG, dans un fichier qu'il télécharge
 * depuis « Mes données » (droit d'accès et de portabilité, § 2.7).
 *
 * Seulement SES données : pas le nom du serveur qui l'a servi, ni les
 * comptes des autres PG qu'il a servis lui-même.
 *
 * Quand une nouvelle table garde une donnée sur un PG, l'ajouter ici (et
 * dans docs/rgpd.md). Le test ExportDonneesTest le rappelle.
 */
class ExportDonnees
{
    public function pour(Pg $pg): array
    {
        $pg->loadMissing('groupes', 'appartenances.role', 'appartenances.niveau');
        $bars = Pians::query()->pluck('nom', 'id');

        return [
            'genere_le' => now()->toIso8601String(),
            'explication' => 'Toutes les données que MyTBK garde sur ton compte. Montants en euros. Voir la page « Confidentialité » du site.',
            'compte' => [
                'numero' => $pg->id,
                'prenom' => $pg->prenom,
                'nom' => $pg->nom,
                'buque' => $pg->buque,
                'fams' => $pg->fams,
                'promo' => $pg->promo,
                'tbk' => $pg->tbk,
                'mail' => $pg->email,
                'identifiant' => $pg->identifiant,
                'telephone' => $pg->telephone,
                'telephone_masque_dans_l_annuaire' => $pg->telephone_masque,
                'notifications_par_mail' => $pg->notifications_mail,
                'notifications_coupees' => $pg->notifications_coupees ?? [],
                'notification_a_chaque_buquage' => $pg->notifications_buquage,
                'etat' => $pg->etat->libelle(),
                'motif_etat' => $pg->motif_etat,
                'compte_asso_bloque_zk' => $pg->zk_asso,
                'compte_asso_motif_du_zk' => $pg->motif_zk_asso,
                'compte_mp_bloque_zk' => $pg->zk_mp,
                'compte_mp_motif_du_zk' => $pg->motif_zk_mp,
                'avec_alcool' => $pg->avec_alcool,
                'sans_alcool_jusqu_au' => $pg->sans_alcool_jusqu_au?->toIso8601String(),
                'sans_alcool_personne_de_confiance_numero' => $pg->personne_confiance_id,
                'sans_alcool_impose_par_un_role' => $pg->sans_alcool_impose_par_id !== null,
                'caisse_comme_d_habitude' => $pg->caisse_comme_d_habitude,
                'caisse_en_ce_moment' => $pg->caisse_en_ce_moment,
                'accueil_raccourcis' => $pg->accueil_raccourcis,
                'accueil_blocs_caches' => $pg->accueil_blocs_caches,
                'accueil_disposition' => $pg->accueil_disposition,
                'poids_kg' => $pg->poids_kg,
                'sexe' => match ($pg->sexe) {
                    'h' => 'homme',
                    'f' => 'femme',
                    default => null,
                },
                'poids_ou_sexe_modifie_le' => $pg->profil_alcool_modifie_le?->toIso8601String(),
                'compte_temporaire_jusqu_au' => $pg->expire_le?->toDateString(),
                'pin_serveur_genere_le' => $pg->pin_genere_le?->toIso8601String(),
                'derniere_connexion_le' => $pg->derniere_connexion_le?->toIso8601String(),
                'cree_le' => $pg->created_at?->toIso8601String(),
            ],
            'appareils_notifications_push' => $pg->pushSubscriptions()->orderBy('id')->get()->map(fn ($a) => [
                'service' => parse_url($a->endpoint, PHP_URL_HOST),
                'depuis' => $a->created_at?->toIso8601String(),
            ])->all(),
            'groupes' => $pg->groupes->pluck('nom')->all(),
            'roles' => $pg->appartenances->map(fn (MembreRole $m) => [
                'role' => $m->role->nom,
                'niveau' => $m->niveau->nom,
                'depuis' => $m->created_at?->toIso8601String(),
            ])->all(),
            'comptes' => collect(Entite::cases())->mapWithKeys(fn (Entite $e) => [
                $e->libelle() => $this->compte($e, $pg, $bars->all()),
            ])->all(),
            'contestations' => Contestation::where('demandeur_pg_id', $pg->id)->orderBy('id')->get()->map(fn (Contestation $c) => [
                'demandee_le' => $c->created_at->toIso8601String(),
                'compte' => $c->entite->libelle(),
                'montant_euros' => $c->montant_centimes / 100,
                'ton_motif' => $c->motif,
                'statut' => $c->statut->libelle(),
                'reponse' => $c->reponse,
            ])->all(),
            'commandes' => Commande::with(['lignes', 'service'])->where('pg_id', $pg->id)->orderBy('id')->get()->map(fn (Commande $c) => [
                'le' => $c->prise_le->toIso8601String(),
                'service' => $c->service->nom,
                'ticket' => $c->ticket,
                'montant_euros' => $c->montant_centimes / 100,
                'statut' => $c->statut->libelle(),
                'lignes' => $c->lignes->map(fn ($l) => ['quantite' => $l->quantite, 'conso' => $l->libelle, 'options' => $l->optionsEnTexte()])->all(),
            ])->all(),
            'commandes_eboutique' => BoutiqueCommande::with(['lignes', 'pians'])->where('pg_id', $pg->id)->orderBy('id')->get()->map(fn (BoutiqueCommande $c) => [
                'le' => $c->passee_le->toIso8601String(),
                'boutique' => $c->pians->nom,
                'montant_euros' => $c->montant_centimes / 100,
                'statut' => $c->statut->libelle(),
                'livraison_estimee' => $c->livraison_estimee_le?->toDateString(),
                'lieu_de_livraison' => $c->lieu_livraison,
                'articles' => $c->lignes->map(fn ($l) => ['quantite' => $l->quantite, 'article' => $l->libelle])->all(),
            ])->all(),
            'rechargements_en_ligne' => RechargementEnLigne::where('pg_id', $pg->id)->orderBy('id')->get()->map(fn (RechargementEnLigne $r) => [
                'le' => $r->created_at->toIso8601String(),
                'montant_euros' => $r->montant_centimes / 100,
                'depuis' => $r->origine === RechargementEnLigne::ORIGINE_CAISSE ? 'QR code en caisse' : 'ton compte',
                'organisation_helloasso' => $r->organisation,
                'statut' => $r->statut->libelle(),
                'commande_helloasso' => $r->commande_helloasso_id,
                'paye_le' => $r->paye_le?->toIso8601String(),
            ])->all(),
            'carte_bleue' => [
                'depenses_declarees' => DepenseCb::where('declarant_pg_id', $pg->id)->orderBy('id')->get()->map(fn (DepenseCb $d) => [
                    'date' => $d->depense_le->toDateString(),
                    'commercant' => $d->commercant,
                    'motif' => $d->motif,
                    'montant_euros' => $d->montant_centimes / 100,
                    'retiree' => $d->annulee_le !== null,
                ])->all(),
                'prets_de_la_carte' => PretCarte::where('pg_id', $pg->id)->orderBy('id')->get()->map(fn (PretCarte $p) => [
                    'prete_le' => $p->prete_le->toIso8601String(),
                    'rendue_le' => $p->rendue_le?->toIso8601String(),
                ])->all(),
            ],
            'reservations_d_amphi' => ReservationAmphi::query()->where('pg_id', $pg->id)->with('plage.amphi')->orderBy('id')->get()->map(fn (ReservationAmphi $r) => [
                'amphi' => $r->plage->amphi->nom,
                'debut' => $r->debut->toIso8601String(),
                'fin' => $r->fin->toIso8601String(),
                'titre' => $r->titre,
                'description' => $r->description,
                'statut' => $r->statut->libelle(),
                'raison_du_gestionnaire' => $r->motif,
                'pdf_depose' => $r->fichier_chemin ? ['nom' => $r->fichier_nom, 'octets' => $r->fichier_taille, 'depose_le' => $r->fichier_depose_le?->toIso8601String()] : null,
            ])->all(),
            // Ventes faites pendant une coupure ou sur feuille papier, puis rattrapées.
            'ventes_hors_ligne' => VenteHorsLigne::query()->where('pg_id', $pg->id)->orderBy('id')->get()->map(fn (VenteHorsLigne $v) => [
                'le' => $v->effectue_le->toIso8601String(),
                'consos' => $v->resume(),
                'montant' => $v->total_centimes / 100,
                'statut' => $v->statut,
                'note' => $v->note,
            ])->all(),
            'sondages' => app(Sondages::class)->pourMesDonnees($pg),
            'annonces' => app(Annonces::class)->pourMesDonnees($pg),
            'propositions' => Proposition::where('pg_id', $pg->id)->orderBy('id')->get()->map(fn (Proposition $p) => [
                'date' => $p->created_at?->toIso8601String(),
                'texte' => $p->texte,
                'reponse' => $p->reponse,
            ])->all(),
            'wifi' => app(Wifi::class)->pourMesDonnees($pg),
            'biaude' => app(Apparences::class)->pourMesDonnees($pg) + app(PartagesBiaude::class)->pourMesDonnees($pg),
            'charte' => DB::table('acceptations_charte')->where('pg_id', $pg->id)->orderBy('id')
                ->get(['version', 'acceptee_le'])->map(fn ($l) => (array) $l)->all(),
            'demandes_effacement' => DemandeEffacement::query()->where('pg_id', $pg->id)->orderBy('id')->get()
                ->map(fn (DemandeEffacement $d) => [
                    'demandee_le' => $d->demandee_le->toIso8601String(),
                    'retiree_le' => $d->retiree_le?->toIso8601String(),
                    'traitee_le' => $d->traitee_le?->toIso8601String(),
                    'decision' => $d->decision,
                    'reponse' => $d->reponse,
                ])->all(),
            'historique_du_compte' => Historique::de($pg)->get()->map(fn (Historique $h) => [
                'le' => $h->created_at?->toIso8601String(),
                'action' => $h->action,
                'details' => $h->details,
                'par_toi' => $h->auteur_pg_id === $pg->id,
            ])->all(),
            'adresses_ip_de_tes_actions' => DB::table('historique')->where('auteur_pg_id', $pg->id)->whereNotNull('ip')
                ->orderBy('id')->get(['created_at', 'action', 'ip'])->map(fn ($l) => (array) $l)->all(),
        ];
    }

    /** @param  array<int, string>  $bars */
    private function compte(Entite $entite, Pg $pg, array $bars): ?array
    {
        $solde = Solde::de($entite)->whereKey($pg->id)->first();
        if (! $solde) {
            return null;
        }

        $mouvements = Mouvement::de($entite)->where('pg_id', $pg->id)->orderBy('id')->get();
        $lignes = DB::connection($entite->connexion())->table('buquage_lignes')
            ->whereIn('mouvement_id', $mouvements->pluck('id'))
            ->orderBy('id')->get()->groupBy('mouvement_id');

        return [
            'solde' => $solde->solde_centimes / 100,
            'mode_absence_depuis' => $solde->absence_depuis?->toIso8601String(),
            'mouvements' => $mouvements->map(fn (Mouvement $m) => [
                'le' => $m->effectue_le->toIso8601String(),
                'type' => $m->type->libelle(),
                'montant' => $m->montant_centimes / 100,
                'bar' => $m->pians_id ? ($bars[$m->pians_id] ?? null) : null,
                'motif' => $m->motif,
                'annule_le_mouvement' => $m->annule_mouvement_id,
                'numero' => $m->id,
                'detail' => ($lignes[$m->id] ?? collect())->map(fn ($l) => [
                    'conso' => $l->libelle,
                    'quantite' => $l->quantite,
                    'prix_unitaire' => $l->prix_unitaire_centimes / 100,
                ])->values()->all(),
            ])->all(),
            'historique_ancien_buqueur' => AncienBuquage::de($entite)->where('pg_id', $pg->id)->orderBy('effectue_le')->orderBy('id')->get()
                ->map(fn (AncienBuquage $b) => [
                    'le' => $b->effectue_le->toIso8601String(),
                    'montant' => $b->montant_centimes / 100,
                    'bar' => $b->pians_id ? ($bars[$b->pians_id] ?? null) : null,
                    'description' => $b->description,
                    'volume_ml' => $b->volume_ml,
                    'annule' => $b->annule,
                ])->all(),
            'envois_entre_pg' => EnvoiEntrePg::de($entite)
                ->where(fn ($q) => $q->where('expediteur_pg_id', $pg->id)->orWhere('destinataire_pg_id', $pg->id))
                ->orderBy('id')->get()->map(fn (EnvoiEntrePg $e) => [
                    'le' => $e->cree_le->toIso8601String(),
                    'sens' => $e->expediteur_pg_id === $pg->id ? 'envoyé' : 'reçu',
                    'montant' => $e->montant_centimes / 100,
                    'avec_le_compte_numero' => $e->expediteur_pg_id === $pg->id ? $e->destinataire_pg_id : $e->expediteur_pg_id,
                    'motif' => $e->motif,
                    'annule_le' => $e->annule_le?->toIso8601String(),
                    'signale_le' => $e->signale_par_pg_id === $pg->id ? $e->signale_le?->toIso8601String() : null,
                    'motif_signalement' => $e->signale_par_pg_id === $pg->id ? $e->motif_signalement : null,
                ])->all(),
        ];
    }
}
