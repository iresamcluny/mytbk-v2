<?php

namespace App\Livewire\Caisse;

use App\Domaines\Alcoolemie\Alcoolemie;
use App\Domaines\Amphis\Horloge;
use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Annuaire\SansAlcool;
use App\Domaines\Annuaire\SansAlcoolRefuse;
use App\Domaines\Argent\BuquageLigne;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Exceptions\IdentifiantDejaUtilise;
use App\Domaines\Argent\Exceptions\OperationRefusee;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\Montant;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Argent\Solde;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Caisse\BuquageRefuse;
use App\Domaines\Caisse\Buqueur;
use App\Domaines\Caisse\Caisse;
use App\Domaines\Caisse\GroupeProduits;
use App\Domaines\Caisse\HorsLigne;
use App\Domaines\Caisse\PinServeur;
use App\Domaines\Caisse\Produit;
use App\Domaines\Caisse\RechercheClient;
use App\Domaines\Caisse\Suggestions;
use App\Domaines\Commandes\Commande;
use App\Domaines\Pians\Pians;
use App\Domaines\Reglages\Reglages;
use App\Domaines\Repro\Repro;
use App\Domaines\Stock\ArticleStock;
use App\Domaines\Stock\Futs;
use App\Domaines\Stock\Stock;
use App\Domaines\Stock\StockRefuse;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * L'écran de buquage (§ 7.1), commun au PC du bar et au mode service.
 *
 * Deux écrans héritent de celui-ci :
 * - Caisse\Ecran : le PC du bar (mode kiosque), PIN du serveur à chaque
 *   validation ;
 * - Service\Caisse : un serveur connecté avec son compte, en mode service,
 *   sans PIN (§ 2.2).
 *
 * Le panier vit dans le navigateur (resources/js/caisse.js) pour que chaque
 * appui sur une tuile soit instantané. Le serveur ne fait confiance à rien
 * de ce qu'il envoie : il relit les consos, les prix et les droits, et tout
 * passe par App\Domaines\Caisse\Buqueur puis le journal comptable.
 *
 * Chaque action revérifie le contexte (PC enregistré, ou mode service et
 * permission de buquer) : voir contexte().
 */
abstract class EcranDeBuquage extends Component
{
    #[Locked]
    public int $piansId;

    #[Locked]
    public ?int $caisseId = null;

    /** Recherche du client (buque, fam's, nom…). */
    public string $recherche = '';

    /** Le client choisi, pour l'affichage : voir ficheClient(). */
    #[Locked]
    public ?array $client = null;

    /** Dernier buquage, pour le bouton « Annuler » des premières secondes. */
    #[Locked]
    public ?array $dernier = null;

    /** Fûts à percuter avant de buquer, proposés au serveur : [['nom' => …, 'reserve' => …]]. */
    #[Locked]
    public array $percussionPropo = [];

    /** Message affiché dans la page : ['type' => succes|alerte|erreur, 'texte' => …]. */
    public ?array $message = null;

    public bool $voirRecents = false;

    // --- Ce qui change entre le PC du bar et le mode service -------------

    /**
     * Revérifie à chaque action que cet écran a le droit de buquer pour ce
     * bar, et renvoie le bar et la caisse éventuelle.
     *
     * @return array{0: Pians, 1: ?Caisse}
     */
    abstract protected function contexte(): array;

    /** Le PC du bar demande le PIN du serveur ; le mode service, non. */
    abstract public function pinRequis(): bool;

    /**
     * Qui sert : le PG du PIN (PC du bar) ou le PG connecté (mode service).
     *
     * @throws BuquageRefuse
     */
    abstract protected function serveur(?string $pin): Pg;

    /**
     * Préférences d'affichage du serveur connecté (mode service). Le PC du bar
     * n'a pas de PG connecté : il garde les valeurs par défaut.
     */
    protected function montrerCommeDHabitude(): bool
    {
        return auth()->user()?->caisse_comme_d_habitude ?? true;
    }

    protected function montrerEnCeMoment(): bool
    {
        return auth()->user()?->caisse_en_ce_moment ?? false;
    }

    // --- Client --------------------------------------------------------------

    /** Entrée dans la recherche : prend le résultat surligné (0 = le premier). */
    public function choisirParRecherche(string $texte, int $rang = 0): void
    {
        [$bar] = $this->contexte();
        $resultats = app(RechercheClient::class)->chercher($texte, $bar);

        if ($pg = $resultats->get($rang) ?? $resultats->first()) {
            $this->choisirClient($pg->id);
        }
    }

    public function choisirClient(int $pgId): void
    {
        [$bar] = $this->contexte();
        $journal = app(Journal::class);
        $pg = Pg::find($pgId);

        if (! $pg || ! $journal->aUnCompte($bar->entite, $pg->id)) {
            $this->signaler('erreur', 'Ce PG n’a pas de compte '.$bar->entite->libelle().'.');

            return;
        }

        $this->client = $this->ficheClient($pg, $bar);
        $this->recherche = '';
        $this->message = null;

        if ($this->client['refus'] !== null) {
            $this->signaler('erreur', $this->client['refus']);
        }
    }

    public function retirerClient(): void
    {
        $this->client = null;
        $this->recherche = '';
    }

    // --- Buquer --------------------------------------------------------------

    /**
     * Valide le panier. Renvoie ce que l'écran doit faire ensuite :
     * 'ok' (panier vidé), 'pin' (PIN faux, on le redemande), 'percussion'
     * (un fût du panier n'est pas percuté et il en reste en stock : on demande
     * au serveur de valider, puis il renvoie $percussion = 'oui' ou 'non') ou 'refus'.
     *
     * @param  list<array{id: int, qte: int}>  $panier
     */
    public function buquer(array $panier, string $uuid, ?string $pin = null, ?string $percussion = null): string
    {
        [$bar, $caisse] = $this->contexte();

        if (! $this->client) {
            $this->signaler('alerte', 'Choisis d’abord le client.');

            return 'refus';
        }

        if (! Str::isUuid($uuid)) {
            $uuid = (string) Str::uuid();
        }

        try {
            $serveur = $this->serveur($pin);
        } catch (BuquageRefuse $e) {
            $this->signaler('erreur', $e->getMessage());

            return 'pin';
        }

        $client = Pg::findOrFail($this->client['id']);

        // Avant de toucher au stock : seul un serveur du bar percute un fût.
        try {
            app(Buqueur::class)->verifierServeur($serveur, $bar);
        } catch (BuquageRefuse $e) {
            $this->signaler('erreur', $e->getMessage());

            return 'refus';
        }

        // Si le réseau coupe, la caisse rappellera qui servait (sans garder son PIN).
        $this->dispatch('serveur-identifie', jeton: app(HorsLigne::class)->jetonServeur($serveur, $bar));

        // Un fût du panier pas encore percuté, avec de la réserve : le serveur valide la percussion.
        $futs = app(Futs::class)->aPercuter($bar, $panier);
        if ($futs->isNotEmpty() && $percussion === null) {
            $this->percussionPropo = $futs->map(fn ($l) => ['nom' => $l['article']->nom, 'reserve' => $l['enReserve']])->all();

            return 'percussion';
        }

        // Percuter avant de buquer : la vente doit compter sur le nouveau fût.
        $percussions = [];
        if ($percussion === 'oui') {
            foreach ($futs as $l) {
                $percussions[] = app(Stock::class)->percuter($l['article'], $serveur, null, 'Percussion proposée à la caisse');
            }
        }

        try {
            $mouvement = app(Buqueur::class)->buquer($bar, $client, $panier, $serveur, $caisse, $uuid);
        } catch (BuquageRefuse|OperationRefusee $e) {
            // Buquage refusé : on défait la percussion, rien n'a été vendu.
            foreach ($percussions as $p) {
                app(Stock::class)->annuler($p, $serveur, 'Buquage refusé, percussion annulée');
            }
            if ($e instanceof IdentifiantDejaUtilise) {
                // Réponse perdue, puis panier modifié : la première vente est passée. La caisse prend un
                // nouvel identifiant ; rien n'est débité sans un nouvel appui.
                $this->signaler('erreur', 'Le buquage d’avant était bien passé : regarde « Récents ». Garde dans le panier seulement ce qui manque, puis buque à nouveau.');

                return 'deja';
            }
            $this->signaler('erreur', $e->getMessage());

            return 'refus';
        }
        $this->percussionPropo = [];
        $this->dispatch('futs-modifies');

        $solde = app(Journal::class)->solde($bar->entite, $client->id);
        $texte = $this->resume($mouvement).' → '.$client->nomAffiche().' · solde '.Montant::formater($solde);

        $this->dernier = [
            'id' => $mouvement->id,
            'serveur' => $serveur->id,
            'texte' => $texte,
            'secondes' => (int) Reglages::valeur('caisse.annulation_immediate_secondes'),
        ];
        $this->signaler($solde < 0 ? 'alerte' : 'succes', $texte.($solde < 0 ? ' (negat’ss)' : ''));
        $this->client = null;
        $this->recherche = '';

        return 'ok';
    }

    /**
     * Le serveur déclare vide un fût en perce (il l'est en vrai avant que
     * l'écran le dise), et peut percuter le suivant d'un geste.
     * Renvoie 'ok', 'pin' (PIN faux) ou 'refus'.
     */
    public function declarerFutVide(int $articleId, bool $percuterLeSuivant, ?string $pin = null): string
    {
        [$bar] = $this->contexte();

        try {
            $serveur = $this->serveur($pin);
            app(Buqueur::class)->verifierServeur($serveur, $bar);
        } catch (BuquageRefuse $e) {
            $this->signaler('erreur', $e->getMessage());

            return 'pin';
        }

        $fut = ArticleStock::where('pians_id', $bar->id)->whereNotNull('fut_volume_cl')->find($articleId);
        if (! $fut) {
            $this->signaler('erreur', 'Ce fût n’existe pas dans ce bar.');

            return 'refus';
        }

        try {
            app(Stock::class)->viderFut($fut, $serveur, $percuterLeSuivant);
        } catch (StockRefuse $e) {
            $this->signaler('erreur', $e->getMessage());

            return 'refus';
        }

        $this->dispatch('futs-modifies');
        $this->signaler('succes', $percuterLeSuivant ? "{$fut->nom} : fût vide, le suivant est percuté." : "{$fut->nom} : fût déclaré vide.");

        return 'ok';
    }

    /** Le bouton « Annuler » sous le message, pendant les premières secondes. */
    public function annulerDernier(): void
    {
        [$bar] = $this->contexte();

        if (! $this->dernier) {
            return;
        }

        $buquage = Mouvement::de($bar->entite)->find($this->dernier['id']);
        $auteur = Pg::find($this->dernier['serveur']);
        $this->dernier = null;

        try {
            app(Buqueur::class)->annuler($buquage, $auteur);
            $this->signaler('succes', 'Buquage annulé.');
        } catch (BuquageRefuse $e) {
            $this->signaler('erreur', $e->getMessage());
        }
    }

    /**
     * Annulation encadrée (§ 3.3) depuis la liste des buquages récents :
     * avec un motif, par le serveur qui a buqué ou un zident.
     */
    public function annulerBuquage(int $mouvementId, string $motif, ?string $pin = null): string
    {
        [$bar] = $this->contexte();

        $buquage = $this->requeteRecents($bar)->find($mouvementId);
        if (! $buquage) {
            $this->signaler('erreur', 'Ce buquage n’est plus annulable ici.');

            return 'refus';
        }

        try {
            $auteur = $this->serveur($pin);
            app(Buqueur::class)->annuler($buquage, $auteur, $motif);
        } catch (BuquageRefuse $e) {
            $this->signaler('erreur', $e->getMessage());

            return str_contains($e->getMessage(), 'PIN') || str_contains($e->getMessage(), 'essais') ? 'pin' : 'refus';
        }

        $this->signaler('succes', 'Buquage annulé : '.$this->resume($buquage).'.');
        $this->voirRecents = false;

        return 'ok';
    }

    // --- Alcoolémie estimée et zockage (§ 2.7) -----------------------------

    /**
     * Recalcule l'alcoolémie du client avec le panier en plus (« si servi »).
     * Appelé par l'écran quand le panier change ; le serveur relit les prix
     * et les degrés, il ne croit que les identifiants et les quantités.
     *
     * @param  list<array{id: int, qte: int}>  $panier
     */
    public function simulerPanier(array $panier): void
    {
        [$bar] = $this->contexte();

        if (! $this->client || ! Alcoolemie::actif()) {
            return;
        }

        $this->client['alcoolemie'] = $this->statutAlcoolemie(Pg::findOrFail($this->client['id']), $bar, $panier);
    }

    /**
     * Le serveur bloque l'alcool du client jusqu'à la fin de la soirée.
     * Renvoie 'ok', 'pin' (PIN faux) ou 'refus'.
     */
    public function zockerAlcool(?string $pin = null): string
    {
        [$bar] = $this->contexte();

        if (! $this->client) {
            return 'refus';
        }

        try {
            $serveur = $this->serveur($pin);
            $fin = app(SansAlcool::class)->zocker(Pg::findOrFail($this->client['id']), $serveur, $bar);
        } catch (BuquageRefuse $e) {
            $this->signaler('erreur', $e->getMessage());

            return 'pin';
        } catch (SansAlcoolRefuse $e) {
            $this->signaler('erreur', $e->getMessage());

            return 'refus';
        }

        $this->rafraichirClient($bar);
        $this->signaler('succes', 'Alcool zocké jusqu’à '.Horloge::afficher($fin, 'H\hi').' (demain si besoin). Tu peux annuler.');

        return 'ok';
    }

    /** Annule le zockage que ce serveur (ou un autre qui en a le droit) a posé. */
    public function annulerZockage(?string $pin = null): string
    {
        [$bar] = $this->contexte();

        if (! $this->client) {
            return 'refus';
        }

        try {
            $serveur = $this->serveur($pin);
            app(SansAlcool::class)->lever(Pg::findOrFail($this->client['id']), $serveur);
        } catch (BuquageRefuse $e) {
            $this->signaler('erreur', $e->getMessage());

            return 'pin';
        } catch (SansAlcoolRefuse $e) {
            $this->signaler('erreur', $e->getMessage());

            return 'refus';
        }

        $this->rafraichirClient($bar);
        $this->signaler('succes', 'Zockage annulé : l’alcool est de nouveau possible.');

        return 'ok';
    }

    public function fermerMessage(): void
    {
        $this->message = null;
    }

    // --- Affichage -----------------------------------------------------------

    public function render()
    {
        [$bar, $caisse] = $this->contexte();

        $produits = Produit::enVente($bar)->with('groupe')->get();
        $groupes = GroupeProduits::where('pians_id', $bar->id)->whereNull('parent_id')->orderBy('ordre')->with('sousGroupes')->get();
        $suggestions = app(Suggestions::class);
        $buquagesRecents = $this->voirRecents ? $this->requeteRecents($bar)->latest('id')->limit(30)->get() : collect();
        $resultats = $this->client === null && trim($this->recherche) !== ''
            ? app(RechercheClient::class)->chercher($this->recherche, $bar)
            : collect();
        $recents = $this->client === null
            ? app(RechercheClient::class)->chercher('', $bar, 6)
            : collect();
        $soldes = $this->soldesParmi($resultats->merge($recents), $bar);

        return view('ecrans.caisse.buquage', [
            'bar' => $bar,
            'caisse' => $caisse,
            'produits' => $produits,
            'groupes' => $groupes,
            'donneesProduits' => $produits->map(fn (Produit $p) => [
                'id' => $p->id,
                'nom' => $p->nom,
                'prix' => $p->prix_centimes,
                'alcool' => $p->estAlcoolisee(),
                'touche' => $p->touche,
                'groupes' => array_values(array_filter([$p->groupe_id, $p->groupe?->parent_id])),
                'favori' => $p->favori,
                'mots' => Str::lower(Str::ascii($p->nom.' '.$p->mots_cles)),
            ])->values(),
            'repro' => app(Repro::class)->pourLaCaisse($bar),
            'enCeMoment' => $this->montrerEnCeMoment() ? $suggestions->plusVendusMaintenant($bar) : [],
            'resultats' => $resultats,
            'recents' => $recents,
            'soldes' => $soldes,
            'negatss' => array_keys(array_filter($soldes, fn (int $centimes) => $centimes < 0)),
            'buquagesRecents' => $buquagesRecents,
            // Les PG (clients et serveurs) sont dans la base principale, même pour le journal MP.
            'pgDesBuquages' => Pg::whereKey($buquagesRecents->pluck('pg_id')->merge($buquagesRecents->pluck('operateur_pg_id'))->filter()->unique())->get()->keyBy('id'),
            'lignesRecents' => BuquageLigne::de($bar->entite)->whereIn('mouvement_id', $buquagesRecents->pluck('id'))->get()->groupBy('mouvement_id'),
            'decouvert' => app(Journal::class)->decouvertAutorise($bar->entite),
            'kiosque' => $this->pinRequis(),
            'longueurPin' => PinServeur::longueur(),
            'horsLigne' => HorsLigne::actif() ? [
                'bar' => $bar->id,
                'poste' => $this->pinRequis(),
                'donnees' => route('caisse.hors-ligne.donnees', absolute: false),
                'envoyer' => route('caisse.hors-ligne.envoyer', absolute: false),
            ] : null,
            // En mode service, la personne connectée est le serveur. Le jeton change à chaque
            // affichage : jamais dans x-data, sinon l'écran repart de zéro et vide le panier.
            'jetonServeur' => HorsLigne::actif() && ! $this->pinRequis() ? app(HorsLigne::class)->jetonServeur(auth()->user(), $bar) : null,
        ]);
    }

    // --- Outils ----------------------------------------------------------------

    /**
     * Le solde, dans l'entité du bar, des PG proposés (résultats de recherche,
     * « À l'instant ») : le serveur voit d'un coup d'œil qui est negat'ss
     * avant de choisir le client. Un PG sans compte dans cette entité n'a pas
     * d'entrée.
     *
     * @param  Collection<int, Pg>  $pgs
     * @return array<int, int> centimes, par identifiant de PG
     */
    private function soldesParmi(Collection $pgs, Pians $bar): array
    {
        if ($pgs->isEmpty()) {
            return [];
        }

        return Solde::de($bar->entite)
            ->whereIn('pg_id', $pgs->pluck('id'))
            ->pluck('solde_centimes', 'pg_id')
            ->map(fn ($centimes) => (int) $centimes)
            ->all();
    }

    /**
     * Ce que l'écran montre du client. « refus » : pourquoi la caisse le
     * refusera (ZK, désactivé), ou null.
     */
    protected function ficheClient(Pg $pg, Pians $bar): array
    {
        $journal = app(Journal::class);

        $refus = match (true) {
            $pg->etat !== EtatCompte::Actif => 'Compte désactivé : voir le trésorier.',
            $pg->estZk($bar->entite) => 'Compte ZK : voir le trésorier.',
            default => null,
        };

        return [
            'id' => $pg->id,
            'nom' => $pg->nomAffiche(),
            'initiales' => $pg->initiales(),
            'solde' => $journal->solde($bar->entite, $pg->id),
            'avecAlcool' => $pg->avec_alcool,
            'absence' => $journal->enModeAbsence($bar->entite, $pg->id),
            'refus' => $refus,
            'habitude' => $this->montrerCommeDHabitude() ? app(Suggestions::class)->commeDHabitude($pg, $bar) : [],
            'alcoolemie' => Alcoolemie::actif() ? $this->statutAlcoolemie($pg, $bar, []) : null,
            // Pour le bouton « Annuler le zockage » : l'alcool bloqué par un serveur, jusqu'à quand.
            'zocke' => app(SansAlcool::class)->estZocke($pg) ? Horloge::afficher($pg->sans_alcool_jusqu_au, 'H\hi') : null,
        ];
    }

    /** Remet la fiche du client à jour (après un zockage ou son annulation). */
    private function rafraichirClient(Pians $bar): void
    {
        $this->client = $this->ficheClient(Pg::findOrFail($this->client['id']), $bar);
    }

    /**
     * L'alcoolémie estimée du client, avec ce que contient le panier.
     * Aucun poids ni sexe : seulement si le profil est complet ou moyen.
     *
     * @param  list<array{id: int, qte: int}>  $panier
     */
    private function statutAlcoolemie(Pg $pg, Pians $bar, array $panier): array
    {
        $quantites = [];
        foreach ($panier as $ligne) {
            $id = (int) ($ligne['id'] ?? 0);
            $qte = (int) ($ligne['qte'] ?? 0);
            if ($id > 0 && $qte > 0) {
                $quantites[$id] = ($quantites[$id] ?? 0) + $qte;
            }
        }

        $lignes = Produit::query()->whereKey(array_keys($quantites))->where('pians_id', $bar->id)->get()
            ->map(fn (Produit $p) => ['degre_dixiemes' => $p->degre_dixiemes, 'volume_cl' => $p->volume_cl, 'quantite' => $quantites[$p->id]])
            ->all();

        return app(Alcoolemie::class)->statut($pg, $lignes)->versTableau();
    }

    /**
     * Les buquages encore annulables par le serveur depuis cet écran : ceux de
     * cette caisse (PC du bar) ou de ce serveur pour ce bar (mode service),
     * pendant le délai du serveur, et pas déjà annulés.
     */
    protected function requeteRecents(Pians $bar)
    {
        $annules = Mouvement::de($bar->entite)->whereNotNull('annule_mouvement_id')->select('annule_mouvement_id');
        $depuis = now()->subMinutes((int) Reglages::valeur('caisse.annulation_serveur_minutes'));

        // Le buquage d'une commande (service burger) ne s'annule pas seul : on annule
        // la commande à son écran, sinon elle reste en cuisine, déjà remboursée.
        $commandes = Commande::query()->where('pians_id', $bar->id)->where('prise_le', '>=', $depuis)->whereNotNull('mouvement_id')->pluck('mouvement_id');

        return Mouvement::de($bar->entite)
            ->where('pians_id', $bar->id)
            ->where('type', TypeMouvement::Conso)
            ->where('canal', Canal::Caisse)
            ->where('enregistre_le', '>=', $depuis)
            ->whereNotIn('id', $annules)
            ->whereNotIn('id', $commandes)
            ->when($this->caisseId, fn ($q) => $q->where('caisse_id', $this->caisseId), fn ($q) => $q->where('operateur_pg_id', auth()->id()));
    }

    /** « 2 Kro, 1 Coca » */
    protected function resume(Mouvement $buquage): string
    {
        return $buquage->lignes()->get()->map(fn ($l) => $l->quantite.' '.$l->libelle)->join(', ') ?: Montant::formater(-$buquage->montant_centimes);
    }

    protected function signaler(string $type, string $texte): void
    {
        $this->message = ['type' => $type, 'texte' => $texte, 'id' => (string) Str::uuid()];
    }
}
