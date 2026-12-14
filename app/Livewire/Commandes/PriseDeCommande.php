<?php

namespace App\Livewire\Commandes;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\Montant;
use App\Domaines\Argent\Solde;
use App\Domaines\Caisse\Produit;
use App\Domaines\Caisse\RechercheClient;
use App\Domaines\Commandes\Commande;
use App\Domaines\Commandes\CommandeRefusee;
use App\Domaines\Commandes\Commandes;
use App\Domaines\Commandes\OptionCommande;
use App\Domaines\Commandes\ServiceCommandes;
use App\Domaines\Commandes\StatutCommande;
use App\Domaines\Droits\Permission;
use App\Domaines\Pians\Pians;
use App\Livewire\Service\BarDuModeService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Prendre une commande (§ 5, point 1) : le comptoir du service burger choisit
 * le client, compose les lignes (avec leurs options) et valide ; la commande
 * est payée par un buquage et part en cuisine avec son numéro de ticket.
 *
 * Un PG ne passe pas commande lui-même : il la suit dans MyTBK. L'écran ne
 * fait confiance à rien de ce qu'il garde côté navigateur : le domaine
 * (App\Domaines\Commandes\Commandes) relit les consos, les options, les prix,
 * les ruptures et les droits.
 */
#[Layout('components.layouts.app.plein-ecran')]
#[Title('Prendre une commande')]
class PriseDeCommande extends Component
{
    use BarDuModeService;

    /** Recherche du client (buque, fam's, nom…). */
    public string $recherche = '';

    /** Le client choisi, pour l'affichage. */
    #[Locked]
    public ?array $client = null;

    /**
     * Les lignes de la commande en cours : [['cle' => 'a1b2', 'produit_id' => 3, 'qte' => 2, 'options' => [4]]].
     * Le domaine relit tout : on ne s'y fie pas pour les prix.
     */
    public array $lignes = [];

    /** La ligne dont on choisit les options. */
    public ?string $ouverte = null;

    /** Anti double envoi : le même identifiant sert au ticket et au buquage. */
    #[Locked]
    public string $uuid = '';

    /** Message affiché dans la page : ['type' => succes|erreur, 'texte' => …]. */
    public ?array $message = null;

    /** La dernière commande prise, pour le bouton « Annuler » juste après. */
    #[Locked]
    public ?int $derniereId = null;

    public function mount(): void
    {
        $this->service();
        $this->uuid = (string) Str::uuid();
    }

    // --- Client --------------------------------------------------------------

    public function choisirClient(int $pgId): void
    {
        $service = $this->service();
        $pg = Pg::find($pgId);

        if (! $pg || ! app(Journal::class)->aUnCompte($service->entite, $pg->id)) {
            $this->signaler('erreur', 'Ce PG n’a pas de compte '.$service->entite->libelle().'.');

            return;
        }

        $this->client = [
            'id' => $pg->id,
            'nom' => $pg->nomAffiche(),
            'solde' => app(Journal::class)->solde($service->entite, $pg->id),
        ];
        $this->recherche = '';
        $this->message = null;
    }

    public function retirerClient(): void
    {
        $this->client = null;
        $this->recherche = '';
    }

    // --- Lignes -----------------------------------------------------------------

    /** Un appui sur une conso : une de plus sur la ligne sans option, ou une nouvelle ligne. */
    public function ajouter(int $produitId): void
    {
        $service = $this->service();
        if (! $this->produitsProposes($service)->has($produitId)) {
            $this->signaler('erreur', 'Cette conso n’est plus disponible.');

            return;
        }

        $this->message = null;
        foreach ($this->lignes as $i => $ligne) {
            if ($ligne['produit_id'] === $produitId && $ligne['options'] === []) {
                $this->lignes[$i]['qte'] = min(99, $ligne['qte'] + 1);
                $this->ouverte = $ligne['cle'];

                return;
            }
        }

        $cle = Str::lower(Str::random(6));
        $this->lignes[] = ['cle' => $cle, 'produit_id' => $produitId, 'qte' => 1, 'options' => []];
        $this->ouverte = $cle;
    }

    public function changerQuantite(string $cle, int $delta): void
    {
        foreach ($this->lignes as $i => $ligne) {
            if ($ligne['cle'] === $cle) {
                $qte = $ligne['qte'] + $delta;
                if ($qte < 1) {
                    $this->retirer($cle);
                } else {
                    $this->lignes[$i]['qte'] = min(99, $qte);
                }

                return;
            }
        }
    }

    public function retirer(string $cle): void
    {
        $this->lignes = array_values(array_filter($this->lignes, fn ($l) => $l['cle'] !== $cle));
        if ($this->ouverte === $cle) {
            $this->ouverte = null;
        }
    }

    public function ouvrir(string $cle): void
    {
        $this->ouverte = $this->ouverte === $cle ? null : $cle;
    }

    public function basculerOption(string $cle, int $optionId): void
    {
        $service = $this->service();
        if (! OptionCommande::proposees($service)->whereKey($optionId)->exists()) {
            $this->signaler('erreur', 'Cette option n’est plus disponible.');

            return;
        }

        foreach ($this->lignes as $i => $ligne) {
            if ($ligne['cle'] === $cle) {
                $options = in_array($optionId, $ligne['options'], true)
                    ? array_values(array_diff($ligne['options'], [$optionId]))
                    : [...$ligne['options'], $optionId];
                $this->lignes[$i]['options'] = $options;

                return;
            }
        }
    }

    public function viderLaCommande(): void
    {
        $this->lignes = [];
        $this->ouverte = null;
        $this->message = null;
    }

    // --- Valider --------------------------------------------------------------------

    public function commander(Commandes $commandes): void
    {
        $service = $this->service();

        if (! $this->client) {
            $this->signaler('erreur', 'Choisis d’abord le client.');

            return;
        }
        if ($this->lignes === []) {
            $this->signaler('erreur', 'La commande est vide.');

            return;
        }

        try {
            $commande = $commandes->prendre(
                $service,
                Pg::findOrFail($this->client['id']),
                array_map(fn ($l) => ['produit_id' => (int) $l['produit_id'], 'qte' => (int) $l['qte'], 'options' => array_map('intval', $l['options'])], $this->lignes),
                Auth::user(),
                $this->uuid,
            );
        } catch (CommandeRefusee $e) {
            $this->signaler('erreur', $e->getMessage());

            return;
        }

        $this->derniereId = $commande->id;
        $this->signaler('succes', "Ticket {$commande->ticket} pour {$this->client['nom']}, ".Montant::formater($commande->montant_centimes).'.');
        $this->client = null;
        $this->recherche = '';
        $this->lignes = [];
        $this->ouverte = null;
        $this->uuid = (string) Str::uuid();
    }

    /** « Annuler » juste après une prise de commande : le ticket n'est pas lancé, le client est remboursé. */
    public function annulerLaDerniere(Commandes $commandes): void
    {
        $service = $this->service();
        $commande = $this->derniereId ? Commande::query()->where('pians_id', $service->id)->find($this->derniereId) : null;

        if (! $commande) {
            return;
        }

        try {
            $commandes->annuler($commande, Auth::user());
        } catch (CommandeRefusee $e) {
            $this->signaler('erreur', $e->getMessage());

            return;
        }

        $this->derniereId = null;
        $this->signaler('succes', "Ticket {$commande->ticket} annulé, le client est remboursé.");
    }

    // --- Affichage ---------------------------------------------------------------------

    public function render()
    {
        $service = $this->service();
        $produits = $this->produitsProposes($service);
        $options = OptionCommande::proposees($service)->get();

        $lignes = [];
        $total = 0;
        foreach ($this->lignes as $ligne) {
            $produit = $produits->get($ligne['produit_id']);
            if (! $produit) {
                continue;
            }
            $choisies = $options->whereIn('id', $ligne['options']);
            $prix = $produit->prix_centimes + $choisies->sum('supplement_centimes');
            $total += $prix * $ligne['qte'];
            $lignes[] = $ligne + ['produit' => $produit, 'choisies' => $choisies, 'prix' => $prix];
        }

        $resultats = collect();
        if (! $this->client) {
            $resultats = app(RechercheClient::class)->chercher($this->recherche, $service);
        }

        // Le solde de chaque PG proposé, comme à la caisse : qui est negat'ss se voit avant de choisir.
        $soldes = $resultats->isEmpty() ? [] : Solde::de($service->entite)
            ->whereIn('pg_id', $resultats->pluck('id'))
            ->pluck('solde_centimes', 'pg_id')
            ->map(fn ($centimes) => (int) $centimes)
            ->all();

        $derniere = $this->derniereId ? Commande::query()->where('pians_id', $service->id)->find($this->derniereId) : null;

        return view('ecrans.commandes.prise', [
            'service' => $service,
            'ouvert' => ServiceCommandes::de($service)?->ouvert ?? false,
            'carte' => $produits->groupBy(fn (Produit $p) => $p->groupe?->nom ?? 'Carte'),
            'options' => $options->groupBy(fn (OptionCommande $o) => $o->groupe ?? 'Options'),
            'lignesAffichees' => $lignes,
            'total' => $total,
            'soldeApres' => $this->client && $this->client['solde'] !== null ? $this->client['solde'] - $total : null,
            'resultats' => $resultats,
            'soldes' => $soldes,
            'peutAnnuler' => $derniere !== null && $derniere->statut === StatutCommande::AFaire,
        ]);
    }

    /** @return Collection<int, Produit> les consos qu'on peut commander, par identifiant */
    private function produitsProposes(Pians $service)
    {
        $enRupture = app(Commandes::class)->produitsEnRupture($service);

        return Produit::enVente($service)->with('groupe')->get()
            ->reject(fn (Produit $p) => in_array($p->id, $enRupture, true))
            ->keyBy('id');
    }

    private function service(): Pians
    {
        $service = $this->barAutorise(Permission::PrendreCommande);
        abort_unless(ServiceCommandes::de($service), 403, 'Ce service ne prend pas de commandes.');

        return $service;
    }

    private function signaler(string $type, string $texte): void
    {
        $this->message = ['type' => $type, 'texte' => $texte];
    }
}
