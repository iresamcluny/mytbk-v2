<?php

namespace App\Domaines\Commandes;

use App\Domaines\Amphis\Horloge;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Exceptions\OperationRefusee;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\LigneBuquage;
use App\Domaines\Argent\Montant;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Caisse\BuquageRefuse;
use App\Domaines\Caisse\Buqueur;
use App\Domaines\Caisse\Produit;
use App\Domaines\Droits\Permission;
use App\Domaines\Historique\Historique;
use App\Domaines\Notifications\Avis;
use App\Domaines\Notifications\TypeNotification;
use App\Domaines\Pians\Pians;
use App\Domaines\Reglages\Reglages;
use App\Domaines\Stock\Stock;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Le module Commandes (§ 5) : prendre une commande, la faire avancer en
 * cuisine, l'annuler, déclarer une rupture.
 *
 * L'argent passe UNIQUEMENT par le journal comptable :
 *
 * - prendre une commande = un buquage (un débit, avec le détail des lignes,
 *   options comprises) ;
 * - annuler = la contre-écriture du buquage, donc un remboursement
 *   automatique ; le stock des articles est remis.
 *
 * Qui peut quoi :
 *
 * - prendre : la permission « prendre commande » sur ce service ;
 * - faire avancer ou reculer, déclarer une rupture : « cuisine » (ou
 *   « prendre commande » pour avancer : celui qui est au comptoir remet le
 *   burger) ;
 * - annuler une commande « à faire » : celui qui l'a prise, ou le comptoir et
 *   la cuisine ; une fois la préparation commencée : un responsable (« annuler
 *   hors délai »), avec son PIN s'il n'est pas celui qui annule.
 *
 * Aucune règle chiffrée ici : tout vient des réglages `commandes.*` et
 * `caisse.montant_max_centimes`.
 */
class Commandes
{
    public function __construct(private Journal $journal, private Buqueur $buqueur, private Stock $stock) {}

    // --- Services ----------------------------------------------------------------

    /**
     * Fait d'un pian's un service de commandes. Réservé aux admins iresam :
     * c'est un module activé par service (§ 6.2).
     *
     * @throws CommandeRefusee
     */
    public function activerService(Pians $pians, Pg $auteur, string $prefixe = 'B'): ServiceCommandes
    {
        if (! $auteur->estAdminIresam() && ! $auteur->aLaPermission(Permission::GererBars)) {
            throw new CommandeRefusee('Il faut être admin iresam, ou avoir « Gérer les bars et caisses », pour activer le module Commandes.');
        }

        $prefixe = mb_strtoupper(trim($prefixe));
        if ($prefixe === '' || mb_strlen($prefixe) > 4 || ! preg_match('/^[A-Z0-9]+$/u', $prefixe)) {
            throw new CommandeRefusee('Le préfixe du ticket tient en 1 à 4 lettres ou chiffres.');
        }

        $service = ServiceCommandes::firstOrCreate(['pians_id' => $pians->id], ['prefixe' => $prefixe, 'ouvert' => true]);
        if ($service->wasRecentlyCreated) {
            Historique::noter('commandes.service_active', $pians, ['prefixe' => $prefixe], $auteur->id);
        }

        return $service;
    }

    /**
     * L'inverse : le pian's ne prend plus de commandes, ses outils Commandes et
     * Cuisine disparaissent. Les anciennes commandes, les options et les
     * ruptures restent en base ; l'écran public est coupé.
     *
     * @throws CommandeRefusee
     */
    public function desactiverService(Pians $pians, Pg $auteur): void
    {
        if (! $auteur->estAdminIresam() && ! $auteur->aLaPermission(Permission::GererBars)) {
            throw new CommandeRefusee('Il faut être admin iresam, ou avoir « Gérer les bars et caisses », pour retirer le module Commandes.');
        }

        DB::transaction(function () use ($pians, $auteur) {
            // Le même verrou qu'à la prise de commande : aucun ticket ne se glisse entre les deux.
            $service = ServiceCommandes::query()->where('pians_id', $pians->id)->lockForUpdate()->first();
            if (! $service) {
                return;
            }

            if (Commande::query()->where('pians_id', $pians->id)->enCours()->exists()) {
                throw new CommandeRefusee("Des commandes de {$pians->nom} sont encore en cours : termine le service depuis l’écran Cuisine d’abord.");
            }

            $service->delete();
            Historique::noter('commandes.service_desactive', $pians, ['prefixe' => $service->prefixe], $auteur->id);
        });
    }

    /** @throws CommandeRefusee */
    public function serviceDe(Pians $pians): ServiceCommandes
    {
        return ServiceCommandes::de($pians) ?? throw new CommandeRefusee("{$pians->nom} ne prend pas de commandes.");
    }

    /** Ouvre ou ferme la prise de commande. Les tickets en cours se terminent normalement. */
    public function ouvrirLeService(Pians $pians, bool $ouvert, Pg $auteur): ServiceCommandes
    {
        $this->exigerCuisine($pians, $auteur);
        $service = $this->serviceDe($pians);

        if ($service->ouvert !== $ouvert) {
            $service->update(['ouvert' => $ouvert]);
            Historique::noter($ouvert ? 'commandes.service_ouvert' : 'commandes.service_ferme', $pians, [], $auteur->id);
        }

        return $service;
    }

    /**
     * Fin de service : ferme la prise de commande et range tous les tickets
     * restés en cours (prêts mais jamais marqués, ou oubliés), qui passent
     * « retirée ». Rien n'est remboursé : un burger pas servi s'annule avant.
     *
     * @return int le nombre de tickets rangés
     */
    public function cloturerLeService(Pians $pians, Pg $auteur): int
    {
        $this->ouvrirLeService($pians, false, $auteur);

        return DB::transaction(function () use ($pians, $auteur) {
            $restants = Commande::query()->where('pians_id', $pians->id)->enCours()->lockForUpdate()->get();
            foreach ($restants as $commande) {
                $commande->update(['statut' => StatutCommande::Retiree, 'retiree_le' => now()]);
            }
            Historique::noter('commandes.service_cloture', $pians, ['tickets_ranges' => $restants->pluck('ticket')->all()], $auteur->id);

            return $restants->count();
        });
    }

    /** La journée de service : elle change à l'heure du réglage (5 h par défaut), pas à minuit. */
    public function jourDeService(): string
    {
        return Horloge::local(now())->subHours((int) Reglages::valeur('commandes.heure_nouveau_jour'))->toDateString();
    }

    // --- Prendre une commande ------------------------------------------------------

    /**
     * Prend une commande et la paie par un buquage (§ 5, point 1).
     *
     * Chaque ligne : ['produit_id' => 12, 'qte' => 2, 'options' => [3, 5]].
     * Le serveur ne fait confiance à rien : il relit les consos, les options,
     * leurs prix et les ruptures. Le même uuid renvoie la commande déjà
     * prise (double envoi), sans débiter deux fois.
     *
     * @param  list<array{produit_id: int, qte: int, options?: list<int>}>  $lignes
     *
     * @throws CommandeRefusee
     */
    public function prendre(Pians $pians, Pg $client, array $lignes, Pg $preneur, string $uuid): Commande
    {
        $service = $this->serviceDe($pians);

        $existante = Commande::query()->where('uuid', $uuid)->first();
        if ($existante) {
            if ($existante->pians_id !== $pians->id || $existante->pg_id !== $client->id) {
                throw new CommandeRefusee('Cet identifiant de commande est déjà utilisé.');
            }

            return $existante->load('lignes');
        }

        if (! $service->ouvert) {
            throw new CommandeRefusee("{$pians->nom} ne prend plus de commandes pour le moment.");
        }

        if (! $preneur->estActifSansZk($pians->entite) || ! $preneur->aLaPermission(Permission::PrendreCommande, $pians)) {
            throw new CommandeRefusee("Tu ne peux pas prendre de commandes pour {$pians->nom}.");
        }

        try {
            $this->buqueur->verifierClient($client, $pians->entite);
        } catch (BuquageRefuse $e) {
            throw new CommandeRefusee($e->getMessage(), 0, $e);
        }

        if (! $this->journal->aUnCompte($pians->entite, $client->id)) {
            throw new CommandeRefusee('Ce PG n’a pas de compte '.$pians->entite->libelle().'.');
        }

        $lignesPreparees = $this->preparerLesLignes($pians, $client, $lignes);
        $total = array_sum(array_map(fn (array $l) => $l['quantite'] * $l['prix_avec_options'], $lignesPreparees));

        if ($total === 0) {
            throw new CommandeRefusee('Une commande de 0 € ne s’enregistre pas.');
        }

        $maximum = (int) Reglages::valeur('caisse.montant_max_centimes');
        if ($total > $maximum) {
            throw new CommandeRefusee('Montant trop élevé pour une seule commande (maximum '.Montant::formater($maximum).').');
        }

        try {
            [$commande, $buquage] = DB::transaction(fn () => $this->creer($pians, $service, $client, $preneur, $lignesPreparees, $total, $uuid));
        } catch (OperationRefusee $e) {
            // Solde insuffisant, mode absence, entité : le journal a refusé, rien n'est enregistré.
            throw new CommandeRefusee($e->getMessage(), 0, $e);
        } catch (QueryException $e) {
            // Deux envois du même uuid en même temps : on renvoie la commande du premier.
            $premiere = Commande::query()->where('uuid', $uuid)->first();
            if ($premiere) {
                return $premiere->load('lignes');
            }
            throw $e;
        }

        // Le stock suit la vente, comme en caisse. Sans effet si c'est déjà fait.
        $this->stock->decompterVente($buquage);

        Historique::noter('commande.prise', $commande, [
            'ticket' => $commande->ticket,
            'montant_centimes' => $total,
            'service_id' => $pians->id,
        ], $preneur->id);

        return $commande->load('lignes');
    }

    /**
     * @param  list<array{produit: Produit, quantite: int, options: list<array{id: int, nom: string, supplement_centimes: int}>, prix_avec_options: int}>  $lignes
     * @return array{0: Commande, 1: Mouvement}
     */
    private function creer(Pians $pians, ServiceCommandes $service, Pg $client, Pg $preneur, array $lignes, int $total, string $uuid): array
    {
        // On verrouille le service : deux commandes simultanées prennent deux numéros différents.
        if (! ServiceCommandes::query()->whereKey($service->id)->lockForUpdate()->first()) {
            throw new CommandeRefusee("{$pians->nom} ne prend pas de commandes.");
        }

        $jour = $this->jourDeService();
        $numero = (int) Commande::query()->where('pians_id', $pians->id)->where('jour', $jour)->max('numero') + 1;

        $commande = Commande::create([
            'uuid' => $uuid,
            'pians_id' => $pians->id,
            'jour' => $jour,
            'numero' => $numero,
            'ticket' => $service->prefixe.'-'.str_pad((string) $numero, 3, '0', STR_PAD_LEFT),
            'pg_id' => $client->id,
            'pris_par_pg_id' => $preneur->id,
            'entite' => $pians->entite,
            'statut' => StatutCommande::AFaire,
            'montant_centimes' => $total,
            'prise_le' => now(),
        ]);

        $lignesBuquage = [];
        foreach ($lignes as $l) {
            $ligne = $commande->lignes()->create([
                'produit_id' => $l['produit']->id,
                'libelle' => $l['produit']->nom,
                'quantite' => $l['quantite'],
                'prix_unitaire_centimes' => $l['produit']->prix_centimes,
                'options' => $l['options'] === [] ? null : $l['options'],
            ]);

            $lignesBuquage[] = new LigneBuquage(
                produitId: $l['produit']->id,
                libelle: mb_substr($ligne->libelleComplet(), 0, 255),
                quantite: $l['quantite'],
                prixUnitaireCentimes: $l['prix_avec_options'],
                degreDixiemes: $l['produit']->degre_dixiemes,
                volumeCl: $l['produit']->volume_cl,
            );
        }

        $buquage = $this->journal->enregistrer(new NouvelleEcriture(
            entite: $pians->entite,
            pgId: $client->id,
            type: TypeMouvement::Conso,
            montantCentimes: -$total,
            canal: Canal::Caisse,
            operateurPgId: $preneur->id,
            piansId: $pians->id,
            motif: 'Commande '.$commande->ticket,
            uuid: $uuid,
            lignes: $lignesBuquage,
        ));

        $commande->update(['mouvement_id' => $buquage->id]);

        return [$commande, $buquage];
    }

    /**
     * Relit les consos et les options demandées, refuse ce qui n'est plus en
     * vente, et regroupe les lignes identiques.
     *
     * @param  list<array{produit_id: int, qte: int, options?: list<int>}>  $demandees
     * @return list<array{produit: Produit, quantite: int, options: list<array{id: int, nom: string, supplement_centimes: int}>, prix_avec_options: int}>
     *
     * @throws CommandeRefusee
     */
    private function preparerLesLignes(Pians $pians, Pg $client, array $demandees): array
    {
        $groupes = [];
        foreach ($demandees as $d) {
            $produitId = (int) ($d['produit_id'] ?? 0);
            $quantite = (int) ($d['qte'] ?? 0);
            if ($produitId < 1 || $quantite < 1) {
                continue;
            }
            $optionIds = array_values(array_unique(array_map('intval', $d['options'] ?? [])));
            sort($optionIds);
            $cle = $produitId.':'.implode(',', $optionIds);
            $groupes[$cle] = [
                'produit_id' => $produitId,
                'quantite' => ($groupes[$cle]['quantite'] ?? 0) + $quantite,
                'option_ids' => $optionIds,
            ];
        }

        if ($groupes === []) {
            throw new CommandeRefusee('La commande est vide.');
        }

        $nombre = array_sum(array_column($groupes, 'quantite'));
        $maximum = (int) Reglages::valeur('commandes.articles_max');
        if ($nombre > $maximum) {
            throw new CommandeRefusee("Trop de consos dans une seule commande (maximum {$maximum}). Fais deux commandes.");
        }

        $enRupture = $this->produitsEnRupture($pians);
        $produits = Produit::query()
            ->whereKey(array_unique(array_column($groupes, 'produit_id')))
            ->where('pians_id', $pians->id)
            ->where('actif', true)
            ->get()
            ->keyBy('id');

        $options = OptionCommande::query()->proposees($pians)->get()->keyBy('id');

        $lignes = [];
        foreach ($groupes as $g) {
            $produit = $produits->get($g['produit_id']);
            if (! $produit || in_array($produit->id, $enRupture, true)) {
                throw new CommandeRefusee('Une conso de la commande n’est plus disponible : vide la commande et recommence.');
            }

            $choisies = [];
            foreach ($g['option_ids'] as $optionId) {
                $option = $options->get($optionId);
                if (! $option) {
                    throw new CommandeRefusee('Une option de la commande n’est plus disponible : vide la commande et recommence.');
                }
                $choisies[] = ['id' => $option->id, 'nom' => $option->nom, 'supplement_centimes' => $option->supplement_centimes];
            }

            $lignes[] = [
                'produit' => $produit,
                'quantite' => $g['quantite'],
                'options' => $choisies,
                'prix_avec_options' => $produit->prix_centimes + array_sum(array_column($choisies, 'supplement_centimes')),
            ];
        }

        $refuses = $this->buqueur->produitsRefusesPour($client, collect($lignes)->pluck('produit')->unique('id'));
        if ($refuses->isNotEmpty()) {
            // Discrétion (§ 2.6) : on ne dit pas pourquoi.
            throw new CommandeRefusee('Produit refusé pour ce compte : '.$refuses->pluck('nom')->join(', ').'.');
        }

        return $lignes;
    }

    // --- Faire avancer ------------------------------------------------------------------

    /**
     * Passe la commande à l'étape suivante (à faire, en préparation, prête,
     * retirée). `$depuis` est l'étape que l'écran montrait : si quelqu'un a
     * déjà fait avancer la commande entre-temps, on ne l'avance pas deux fois.
     *
     * @throws CommandeRefusee
     */
    public function avancer(Commande $commande, Pg $auteur, ?StatutCommande $depuis = null): Commande
    {
        return $this->changerDEtape($commande, $auteur, $depuis, fn (StatutCommande $s) => $s->suivant(), 'avance');
    }

    /** Revient à l'étape d'avant (une erreur d'appui) : le retour en arrière de la cuisine. */
    public function reculer(Commande $commande, Pg $auteur, ?StatutCommande $depuis = null): Commande
    {
        return $this->changerDEtape($commande, $auteur, $depuis, fn (StatutCommande $s) => $s->precedent(), 'recule');
    }

    /** @param  callable(StatutCommande): ?StatutCommande  $cible */
    private function changerDEtape(Commande $commande, Pg $auteur, ?StatutCommande $depuis, callable $cible, string $verbe): Commande
    {
        $service = Pians::findOrFail($commande->pians_id);
        $this->exigerCuisineOuComptoir($service, $auteur);

        return DB::transaction(function () use ($commande, $auteur, $depuis, $cible, $verbe) {
            $courante = Commande::query()->whereKey($commande->id)->lockForUpdate()->firstOrFail();

            if ($depuis !== null && $courante->statut !== $depuis) {
                // Quelqu'un a déjà appuyé : on affiche l'état réel, sans rien refaire.
                return $courante;
            }

            $nouveau = $cible($courante->statut);
            if ($nouveau === null) {
                throw new CommandeRefusee($courante->statut === StatutCommande::Annulee
                    ? 'Cette commande est annulée.'
                    : 'Cette commande ne peut pas '.($verbe === 'avance' ? 'avancer' : 'reculer').' : elle est « '.mb_strtolower($courante->statut->libelle()).' ».');
            }

            $reculer = $verbe === 'recule';
            $colonnes = ['statut' => $nouveau];
            // Les heures de chaque étape : en reculant, on efface celle qu'on quitte.
            $colonneDeLEtape = fn (StatutCommande $s) => match ($s) {
                StatutCommande::EnPreparation => 'en_preparation_le',
                StatutCommande::Prete => 'prete_le',
                StatutCommande::Retiree => 'retiree_le',
                default => null,
            };
            if ($reculer) {
                if ($quittee = $colonneDeLEtape($courante->statut)) {
                    $colonnes[$quittee] = null;
                }
            } elseif ($atteinte = $colonneDeLEtape($nouveau)) {
                $colonnes[$atteinte] = now();
            }

            $courante->update($colonnes);
            if (! $reculer && $nouveau === StatutCommande::Prete) {
                // Envoyé après la transaction (Avis) : jamais pour une étape annulée par erreur.
                $courante->client?->notify(new Avis(TypeNotification::Commande, 'Commande prête', 'Ta commande '.$courante->ticket.' est prête : viens la chercher.', route('accueil')));
            }
            Historique::noter('commande.'.($reculer ? 'recule' : 'avance'), $courante, [
                'ticket' => $courante->ticket,
                'de' => $depuis?->value ?? $commande->statut->value,
                'vers' => $nouveau->value,
            ], $auteur->id);

            return $courante;
        });
    }

    // --- Annuler -------------------------------------------------------------------------

    /**
     * Annule une commande et rembourse le client (contre-écriture du buquage),
     * puis remet le stock (§ 5, point 4).
     *
     * - « À faire » : celui qui l'a prise, la cuisine ou le comptoir, sans motif ;
     * - préparation commencée : un responsable (permission « annuler hors
     *   délai »), avec un motif. `$responsable` est celui dont on a lu le PIN ;
     *   sans lui, c'est l'auteur qui doit l'être ;
     * - déjà retirée : refusé ici, le trésorier annule le buquage.
     *
     * @throws CommandeRefusee
     */
    public function annuler(Commande $commande, Pg $auteur, ?Pg $responsable = null, ?string $motif = null): Commande
    {
        $service = Pians::findOrFail($commande->pians_id);
        $motif = trim((string) $motif) ?: null;

        return DB::transaction(function () use ($commande, $service, $auteur, $responsable, $motif) {
            $courante = Commande::query()->whereKey($commande->id)->lockForUpdate()->firstOrFail();

            if ($courante->statut === StatutCommande::Annulee) {
                throw new CommandeRefusee('Cette commande est déjà annulée.');
            }
            if ($courante->statut === StatutCommande::Retiree) {
                throw new CommandeRefusee('Cette commande est déjà retirée : demande au trésorier d’annuler le buquage.');
            }

            if ($courante->statut === StatutCommande::AFaire) {
                $peut = $courante->pris_par_pg_id === $auteur->id
                    || $auteur->aLaPermission(Permission::Cuisine, $service)
                    || $auteur->aLaPermission(Permission::PrendreCommande, $service)
                    || $auteur->aLaPermission(Permission::AnnulerHorsDelai, $service);
                if (! $peut) {
                    throw new CommandeRefusee('Seul le comptoir, la cuisine ou un responsable annule cette commande.');
                }
            } else {
                $responsable ??= $auteur;
                if (! $responsable->estActifSansZk($service->entite) || ! $responsable->aLaPermission(Permission::AnnulerHorsDelai, $service)) {
                    throw new CommandeRefusee('La préparation a commencé : il faut le PIN d’un responsable du service.');
                }
                if ($motif === null) {
                    throw new CommandeRefusee('Indique un motif pour annuler une commande déjà en préparation.');
                }
            }

            $buquage = $courante->buquage();
            if (! $buquage) {
                throw new CommandeRefusee('Le buquage de cette commande est introuvable : préviens le trésorier.');
            }

            try {
                $remboursement = $this->journal->annuler($buquage, Canal::Caisse, $auteur->id, $motif ?? 'Commande '.$courante->ticket.' annulée');
            } catch (OperationRefusee $e) {
                throw new CommandeRefusee($e->getMessage(), 0, $e);
            }

            $this->stock->remettreVente($buquage);

            $courante->update([
                'statut' => StatutCommande::Annulee,
                'remboursement_id' => $remboursement->id,
                'annulee_le' => now(),
                'annulee_par_pg_id' => $responsable?->id ?? $auteur->id,
                'motif_annulation' => $motif,
            ]);

            Historique::noter('commande.annulee', $courante, [
                'ticket' => $courante->ticket,
                'montant_centimes' => $courante->montant_centimes,
                'depuis' => $commande->statut->value,
                'responsable_pg_id' => $responsable?->id,
                'motif' => $motif,
            ], $auteur->id);

            return $courante;
        });
    }

    // --- Ruptures ---------------------------------------------------------------------------

    /** @return list<int> les identifiants des consos du service en rupture */
    public function produitsEnRupture(Pians $pians): array
    {
        return DB::table('commande_ruptures')
            ->join('produits', 'produits.id', '=', 'commande_ruptures.produit_id')
            ->where('produits.pians_id', $pians->id)
            ->pluck('commande_ruptures.produit_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Une conso en rupture disparaît de la prise de commande ; la fin de
     * rupture la remet (§ 5, point 4).
     */
    public function declarerRuptureProduit(Pians $pians, Produit $produit, bool $enRupture, Pg $auteur): void
    {
        $this->exigerGestionDesRuptures($pians, $auteur);
        $this->serviceDe($pians);
        abort_unless($produit->pians_id === $pians->id, 404);

        if ($enRupture) {
            DB::table('commande_ruptures')->insertOrIgnore([
                'produit_id' => $produit->id, 'declaree_par_pg_id' => $auteur->id, 'declaree_le' => now(),
            ]);
        } else {
            DB::table('commande_ruptures')->where('produit_id', $produit->id)->delete();
        }

        Historique::noter($enRupture ? 'commande.rupture' : 'commande.fin_de_rupture', $produit, ['service_id' => $pians->id], $auteur->id);
    }

    public function declarerRuptureOption(Pians $pians, OptionCommande $option, bool $enRupture, Pg $auteur): void
    {
        $this->exigerGestionDesRuptures($pians, $auteur);
        abort_unless($option->pians_id === $pians->id, 404);

        $option->update(['en_rupture' => $enRupture]);
        Historique::noter($enRupture ? 'commande.rupture_option' : 'commande.fin_de_rupture_option', $option, ['service_id' => $pians->id], $auteur->id);
    }

    // --- Ce que la cuisine voit --------------------------------------------------------------

    /**
     * Les commandes de l'écran cuisine : celles en cours, plus les retirées
     * des dernières minutes (réglage), de la plus ancienne à la plus récente.
     *
     * @return Collection<int, Commande>
     */
    public function pourLaCuisine(Pians $pians): Collection
    {
        $depuis = now()->subMinutes((int) Reglages::valeur('commandes.retirees_visibles_minutes'));

        return Commande::query()
            ->with(['lignes', 'client'])
            ->where('pians_id', $pians->id)
            ->where(fn ($q) => $q->enCours()->orWhere(fn ($r) => $r->where('statut', StatutCommande::Retiree->value)->where('retiree_le', '>=', $depuis)))
            ->orderBy('prise_le')
            ->orderBy('id')
            ->get();
    }

    /**
     * Le récap de production (§ 5, point 2) : « 12 burgers à lancer, dont 3
     * végé ». Pour chaque conso, la quantité des commandes à faire, celle des
     * commandes en préparation, et les options choisies.
     *
     * @param  ?Collection<int, Commande>  $commandes  les tickets de pourLaCuisine() s'ils sont déjà lus
     * @return array{a_lancer: list<array{libelle: string, quantite: int, options: array<string, int>}>, en_cours: list<array{libelle: string, quantite: int, options: array<string, int>}>, total_a_lancer: int, total_en_cours: int}
     */
    public function recap(Pians $pians, ?Collection $commandes = null): array
    {
        $commandes ??= $this->pourLaCuisine($pians);

        $parEtape = fn (StatutCommande $statut) => $this->totaliser($commandes->where('statut', $statut));
        $aLancer = $parEtape(StatutCommande::AFaire);
        $enCours = $parEtape(StatutCommande::EnPreparation);

        return [
            'a_lancer' => $aLancer,
            'en_cours' => $enCours,
            'total_a_lancer' => array_sum(array_column($aLancer, 'quantite')),
            'total_en_cours' => array_sum(array_column($enCours, 'quantite')),
        ];
    }

    /**
     * Le bilan d'une journée de service (§ 5) : combien de tickets, combien
     * encaissé, ce qui s'est vendu (consos et options), ce qui a été annulé et
     * pourquoi, l'attente moyenne. Pour la cuisine, en fin de service.
     *
     * @param  string  $jour  Journée de service (Y-m-d), comme `jourDeService()`.
     * @return array{jour: string, tickets: int, encaisse_centimes: int, rembourse_centimes: int, consos: list<array{libelle: string, quantite: int, montant_centimes: int, options: array<string, int>}>, total_consos: int, annulations: list<array{ticket: string, motif: ?string, montant_centimes: int, apres_preparation: bool}>, attente_moyenne: ?int, attente_max: ?int}
     *
     * @throws CommandeRefusee
     */
    public function bilan(Pians $pians, Pg $auteur, string $jour): array
    {
        $this->exigerCuisine($pians, $auteur);

        $commandes = Commande::query()->with('lignes')->where('pians_id', $pians->id)->where('jour', $jour)->orderBy('numero')->get();
        // Une commande retirée puis remboursée par le trésorier reste « retirée » : son buquage, lui, est annulé.
        $remboursements = Mouvement::de($pians->entite)->whereIn('annule_mouvement_id', $commandes->pluck('mouvement_id')->filter())->pluck('motif', 'annule_mouvement_id');
        [$annulees, $servies] = $commandes->partition(fn (Commande $c) => $c->statut === StatutCommande::Annulee || $remboursements->has($c->mouvement_id));

        $consos = [];
        foreach ($servies->flatMap->lignes as $ligne) {
            $cle = $ligne->produit_id ?? $ligne->libelle;
            $consos[$cle] ??= ['libelle' => $ligne->libelle, 'quantite' => 0, 'montant_centimes' => 0, 'options' => []];
            $consos[$cle]['quantite'] += $ligne->quantite;
            $supplements = 0;
            foreach ($ligne->options ?? [] as $option) {
                $consos[$cle]['options'][$option['nom']] = ($consos[$cle]['options'][$option['nom']] ?? 0) + $ligne->quantite;
                $supplements += (int) ($option['supplement_centimes'] ?? 0);
            }
            $consos[$cle]['montant_centimes'] += $ligne->quantite * ($ligne->prix_unitaire_centimes + $supplements);
        }
        usort($consos, fn ($a, $b) => [$b['quantite'], $a['libelle']] <=> [$a['quantite'], $b['libelle']]);
        foreach ($consos as &$conso) {
            arsort($conso['options']);
        }
        unset($conso);

        $attentes = $servies->filter(fn (Commande $c) => $c->prete_le !== null)->map(fn (Commande $c) => (int) $c->prise_le->diffInMinutes($c->prete_le, true));

        return [
            'jour' => $jour,
            'tickets' => $servies->count(),
            'encaisse_centimes' => (int) $servies->sum('montant_centimes'),
            'rembourse_centimes' => (int) $annulees->sum('montant_centimes'),
            'consos' => $consos,
            'total_consos' => array_sum(array_column($consos, 'quantite')),
            'annulations' => $annulees->map(fn (Commande $c) => [
                'ticket' => $c->ticket,
                'motif' => $c->motif_annulation ?? ($c->statut === StatutCommande::Annulee ? null : $remboursements[$c->mouvement_id]),
                'montant_centimes' => $c->montant_centimes,
                'apres_preparation' => $c->en_preparation_le !== null,
            ])->values()->all(),
            'attente_moyenne' => $attentes->isEmpty() ? null : (int) round($attentes->avg()),
            'attente_max' => $attentes->isEmpty() ? null : (int) $attentes->max(),
        ];
    }

    /**
     * @param  Collection<int, Commande>  $commandes
     * @return list<array{libelle: string, quantite: int, options: array<string, int>}>
     */
    private function totaliser(Collection $commandes): array
    {
        $totaux = [];
        foreach ($commandes->flatMap->lignes as $ligne) {
            $cle = $ligne->produit_id ?? $ligne->libelle;
            $totaux[$cle] ??= ['libelle' => $ligne->libelle, 'quantite' => 0, 'options' => []];
            $totaux[$cle]['quantite'] += $ligne->quantite;
            foreach ($ligne->options ?? [] as $option) {
                $totaux[$cle]['options'][$option['nom']] = ($totaux[$cle]['options'][$option['nom']] ?? 0) + $ligne->quantite;
            }
        }

        usort($totaux, fn ($a, $b) => [$b['quantite'], $a['libelle']] <=> [$a['quantite'], $b['libelle']]);
        foreach ($totaux as &$t) {
            arsort($t['options']);
        }

        return $totaux;
    }

    // --- Ce que voit le client ----------------------------------------------------------------

    /**
     * Les commandes d'un PG pour l'accueil MyTBK : celles en cours, plus
     * celles terminées (retirées ou annulées) depuis peu, la plus récente
     * d'abord. Le client suit sa commande ; il ne la passe pas (§ 5).
     *
     * @return Collection<int, Commande>
     */
    public function suiviDuPg(Pg $pg): Collection
    {
        $depuis = now()->subMinutes((int) Reglages::valeur('commandes.suivi_termine_minutes'));

        return Commande::query()
            ->with(['lignes', 'service'])
            ->where('pg_id', $pg->id)
            ->where(fn ($q) => $q->enCours()->orWhere(fn ($r) => $r->whereIn('statut', [StatutCommande::Retiree->value, StatutCommande::Annulee->value])->where('updated_at', '>=', $depuis)))
            ->orderByDesc('prise_le')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * L'historique d'un PG (la page « Mes commandes »), de la plus récente à la plus ancienne.
     *
     * @return Collection<int, Commande>
     */
    public function historiqueDuPg(Pg $pg, int $limite = 50): Collection
    {
        return Commande::query()->with(['lignes', 'service'])->where('pg_id', $pg->id)->orderByDesc('prise_le')->orderByDesc('id')->limit($limite)->get();
    }

    // --- Écran public des numéros prêts ------------------------------------------------------

    /**
     * Crée (ou change) l'adresse secrète de l'écran public du service : un
     * écran de la salle qui affiche seulement les numéros de ticket, jamais
     * un nom. Qui connaît l'adresse le voit : on la change quand on veut.
     *
     * @throws CommandeRefusee
     */
    public function activerEcranPublic(Pians $pians, Pg $auteur): ServiceCommandes
    {
        $this->exigerCuisine($pians, $auteur);
        $service = $this->serviceDe($pians);
        $nouveau = $service->jeton_ecran === null;

        $service->update(['jeton_ecran' => ServiceCommandes::nouveauJeton()]);
        Historique::noter($nouveau ? 'commandes.ecran_public_active' : 'commandes.ecran_public_renouvele', $pians, [], $auteur->id);

        return $service;
    }

    public function couperEcranPublic(Pians $pians, Pg $auteur): ServiceCommandes
    {
        $this->exigerCuisine($pians, $auteur);
        $service = $this->serviceDe($pians);

        if ($service->jeton_ecran !== null) {
            $service->update(['jeton_ecran' => null]);
            Historique::noter('commandes.ecran_public_coupe', $pians, [], $auteur->id);
        }

        return $service;
    }

    /**
     * Les numéros de l'écran public : seulement des tickets, sans nom ni montant.
     * Ceux du service en cours : les numéros repartent de 1 chaque jour, un
     * vieux « B-003 » jamais retiré ferait venir trop tôt le client du nouveau.
     *
     * @return array{en_preparation: list<string>, pretes: list<string>}
     */
    public function numerosPourLEcranPublic(Pians $pians): array
    {
        $tickets = Commande::query()->where('pians_id', $pians->id)
            ->whereDate('jour', $this->jourDeService())
            ->whereIn('statut', [StatutCommande::AFaire->value, StatutCommande::EnPreparation->value, StatutCommande::Prete->value])
            ->orderBy('prise_le')->orderBy('id')->get(['ticket', 'statut']);

        return [
            'en_preparation' => $tickets->filter(fn ($c) => $c->statut !== StatutCommande::Prete)->pluck('ticket')->values()->all(),
            'pretes' => $tickets->filter(fn ($c) => $c->statut === StatutCommande::Prete)->pluck('ticket')->values()->all(),
        ];
    }

    // --- Droits -----------------------------------------------------------------------------------

    private function exigerCuisine(Pians $service, Pg $auteur): void
    {
        if (! $auteur->aLaPermission(Permission::Cuisine, $service)) {
            throw new CommandeRefusee('Il faut le rôle cuisine de ce service.');
        }
    }

    private function exigerCuisineOuComptoir(Pians $service, Pg $auteur): void
    {
        if (! $auteur->aLaPermission(Permission::Cuisine, $service) && ! $auteur->aLaPermission(Permission::PrendreCommande, $service)) {
            throw new CommandeRefusee('Il faut le rôle cuisine ou comptoir de ce service.');
        }
    }

    private function exigerGestionDesRuptures(Pians $service, Pg $auteur): void
    {
        if (! $auteur->aLaPermission(Permission::Cuisine, $service) && ! $auteur->aLaPermission(Permission::GererProduits, $service)) {
            throw new CommandeRefusee('Il faut le rôle cuisine ou celui qui gère la carte de ce service.');
        }
    }
}
