<?php

namespace App\Livewire\Caisse;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\BuquageLigne;
use App\Domaines\Argent\Exceptions\OperationRefusee;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\Montant;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Caisse\BuquageRefuse;
use App\Domaines\Caisse\Buqueur;
use App\Domaines\Caisse\Caisse;
use App\Domaines\Caisse\GroupeProduits;
use App\Domaines\Caisse\Produit;
use App\Domaines\Caisse\RechercheClient;
use App\Domaines\Caisse\Suggestions;
use App\Domaines\Pians\Pians;
use App\Domaines\Reglages\Reglages;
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
     * 'ok' (panier vidé), 'pin' (PIN faux, on le redemande) ou 'refus'.
     *
     * @param  list<array{id: int, qte: int}>  $panier
     */
    public function buquer(array $panier, string $uuid, ?string $pin = null): string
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

        try {
            $mouvement = app(Buqueur::class)->buquer($bar, $client, $panier, $serveur, $caisse, $uuid);
        } catch (BuquageRefuse|OperationRefusee $e) {
            $this->signaler('erreur', $e->getMessage());

            return 'refus';
        }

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

    public function fermerMessage(): void
    {
        $this->message = null;
    }

    // --- Affichage -----------------------------------------------------------

    public function render()
    {
        [$bar, $caisse] = $this->contexte();

        $produits = Produit::enVente($bar)->get();
        $groupes = GroupeProduits::where('pians_id', $bar->id)->whereNull('parent_id')->orderBy('ordre')->with('sousGroupes')->get();
        $suggestions = app(Suggestions::class);
        $buquagesRecents = $this->voirRecents ? $this->requeteRecents($bar)->latest('id')->limit(30)->get() : collect();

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
            'enCeMoment' => $suggestions->plusVendusMaintenant($bar),
            'resultats' => $this->client === null && trim($this->recherche) !== ''
                ? app(RechercheClient::class)->chercher($this->recherche, $bar)
                : collect(),
            'recents' => $this->client === null
                ? app(RechercheClient::class)->chercher('', $bar, 6)
                : collect(),
            'buquagesRecents' => $buquagesRecents,
            // Les PG (clients et serveurs) sont dans la base principale, même pour le journal MP.
            'pgDesBuquages' => Pg::whereKey($buquagesRecents->pluck('pg_id')->merge($buquagesRecents->pluck('operateur_pg_id'))->filter()->unique())->get()->keyBy('id'),
            'lignesRecents' => BuquageLigne::de($bar->entite)->whereIn('mouvement_id', $buquagesRecents->pluck('id'))->get()->groupBy('mouvement_id'),
            'decouvert' => app(Journal::class)->decouvertAutorise($bar->entite),
            'kiosque' => $this->pinRequis(),
        ]);
    }

    // --- Outils ----------------------------------------------------------------

    /**
     * Ce que l'écran montre du client. « refus » : pourquoi la caisse le
     * refusera (ZK, désactivé), ou null.
     */
    protected function ficheClient(Pg $pg, Pians $bar): array
    {
        $journal = app(Journal::class);

        $refus = match ($pg->etat) {
            EtatCompte::Actif => null,
            EtatCompte::Bloque => 'Compte ZK : voir le trésorier.',
            default => 'Compte désactivé : voir le trésorier.',
        };

        return [
            'id' => $pg->id,
            'nom' => $pg->nomAffiche(),
            'initiales' => $pg->initiales(),
            'solde' => $journal->solde($bar->entite, $pg->id),
            'avecAlcool' => $pg->avec_alcool,
            'absence' => $journal->enModeAbsence($bar->entite, $pg->id),
            'refus' => $refus,
            'habitude' => app(Suggestions::class)->commeDHabitude($pg, $bar),
        ];
    }

    /**
     * Les buquages encore annulables par le serveur depuis cet écran : ceux de
     * cette caisse (PC du bar) ou de ce serveur pour ce bar (mode service),
     * pendant le délai du serveur, et pas déjà annulés.
     */
    protected function requeteRecents(Pians $bar)
    {
        $annules = Mouvement::de($bar->entite)->whereNotNull('annule_mouvement_id')->select('annule_mouvement_id');

        return Mouvement::de($bar->entite)
            ->where('pians_id', $bar->id)
            ->where('type', TypeMouvement::Conso)
            ->where('enregistre_le', '>=', now()->subMinutes((int) Reglages::valeur('caisse.annulation_serveur_minutes')))
            ->whereNotIn('id', $annules)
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
