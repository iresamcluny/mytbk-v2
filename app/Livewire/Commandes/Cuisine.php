<?php

namespace App\Livewire\Commandes;

use App\Domaines\Caisse\PinBloque;
use App\Domaines\Caisse\PinServeur;
use App\Domaines\Caisse\Produit;
use App\Domaines\Commandes\Commande;
use App\Domaines\Commandes\CommandeRefusee;
use App\Domaines\Commandes\Commandes;
use App\Domaines\Commandes\OptionCommande;
use App\Domaines\Commandes\ServiceCommandes;
use App\Domaines\Commandes\StatutCommande;
use App\Domaines\Droits\Permission;
use App\Domaines\Pians\Pians;
use App\Domaines\Reglages\Reglages;
use App\Livewire\Service\BarDuModeService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * L'écran cuisine (§ 5, point 2) : les tickets en colonnes (à faire, en
 * préparation, prête, retirée) qu'on fait avancer d'un appui, avec le chrono
 * qui passe à l'orange puis au rouge, le récap de production, et les
 * ruptures. L'écran se rafraîchit seul toutes les 5 secondes.
 *
 * Toute la logique est dans App\Domaines\Commandes\Commandes.
 */
#[Title('Cuisine')]
class Cuisine extends Component
{
    use BarDuModeService;

    /** Le ticket dont on prépare l'annulation (formulaire sous le ticket). */
    public ?int $annulation = null;

    public string $motif = '';

    public string $pin = '';

    /** Message : ['type' => succes|erreur, 'texte' => …]. */
    public ?array $message = null;

    public function avancer(int $id, string $depuis, Commandes $commandes): void
    {
        $this->agir(fn (Pians $service) => $commandes->avancer($this->commande($service, $id), Auth::user(), StatutCommande::tryFrom($depuis)));
    }

    public function reculer(int $id, string $depuis, Commandes $commandes): void
    {
        $this->agir(fn (Pians $service) => $commandes->reculer($this->commande($service, $id), Auth::user(), StatutCommande::tryFrom($depuis)));
    }

    public function demanderAnnulation(int $id): void
    {
        $this->service();
        $this->annulation = $id;
        $this->motif = '';
        $this->pin = '';
        $this->message = null;
    }

    public function garder(): void
    {
        $this->reset('annulation', 'motif', 'pin');
    }

    public function annuler(Commandes $commandes, PinServeur $pins): void
    {
        $service = $this->service();
        $commande = $this->annulation ? $this->commande($service, $this->annulation) : null;
        if (! $commande) {
            return;
        }

        try {
            $responsable = $this->pin !== '' ? $pins->identifierPourService($this->pin, $service) : null;
            if ($this->pin !== '' && ! $responsable) {
                throw new CommandeRefusee('PIN inconnu.');
            }
            $annulee = $commandes->annuler($commande, Auth::user(), $responsable, $this->motif);
        } catch (CommandeRefusee|PinBloque $e) {
            $this->pin = '';
            $this->signaler('erreur', $e->getMessage());

            return;
        }

        $this->garder();
        $this->signaler('succes', "Ticket {$annulee->ticket} annulé, le client est remboursé.");
    }

    public function basculerRuptureProduit(int $id, Commandes $commandes): void
    {
        $this->agir(function (Pians $service) use ($id, $commandes) {
            $produit = Produit::query()->where('pians_id', $service->id)->findOrFail($id);
            $enRupture = in_array($produit->id, $commandes->produitsEnRupture($service), true);
            $commandes->declarerRuptureProduit($service, $produit, ! $enRupture, Auth::user());
        });
    }

    public function basculerRuptureOption(int $id, Commandes $commandes): void
    {
        $this->agir(function (Pians $service) use ($id, $commandes) {
            $option = OptionCommande::query()->where('pians_id', $service->id)->findOrFail($id);
            $commandes->declarerRuptureOption($service, $option, ! $option->en_rupture, Auth::user());
        });
    }

    public function ouvrirLeService(bool $ouvert, Commandes $commandes): void
    {
        $this->agir(fn (Pians $service) => $commandes->ouvrirLeService($service, $ouvert, Auth::user()));
    }

    /** Fin de service : on ferme, et les tickets oubliés sortent de l'écran et de l'accueil des PG. */
    public function cloturer(Commandes $commandes): void
    {
        try {
            $ranges = $commandes->cloturerLeService($this->service(), Auth::user());
        } catch (CommandeRefusee $e) {
            $this->signaler('erreur', $e->getMessage());

            return;
        }

        $this->garder();
        $this->signaler('succes', match ($ranges) {
            0 => 'Service clôturé.',
            1 => 'Service clôturé, 1 ticket rangé dans « Retirée ».',
            default => "Service clôturé, $ranges tickets rangés dans « Retirée ».",
        });
    }

    public function activerEcranPublic(Commandes $commandes): void
    {
        $this->agir(fn (Pians $service) => $commandes->activerEcranPublic($service, Auth::user()));
    }

    public function couperEcranPublic(Commandes $commandes): void
    {
        $this->agir(fn (Pians $service) => $commandes->couperEcranPublic($service, Auth::user()));
    }

    public function render(Commandes $commandes)
    {
        $service = $this->barAutorise(Permission::Cuisine);
        $prise = $this->priseDeCommandes($service);
        $tickets = $commandes->pourLaCuisine($service);
        $enRupture = $commandes->produitsEnRupture($service);

        return view('ecrans.commandes.cuisine', [
            'service' => $service,
            'ouvert' => $prise->ouvert,
            'tickets_en_cours' => [
                'pas_prets' => $tickets->whereIn('statut', [StatutCommande::AFaire, StatutCommande::EnPreparation])->count(),
                'prets' => $tickets->where('statut', StatutCommande::Prete)->count(),
            ],
            'jetonEcran' => $prise->jeton_ecran,
            'colonnes' => collect([StatutCommande::AFaire, StatutCommande::EnPreparation, StatutCommande::Prete, StatutCommande::Retiree])
                ->mapWithKeys(fn (StatutCommande $s) => [$s->value => $tickets->where('statut', $s)->values()]),
            'statuts' => [StatutCommande::AFaire, StatutCommande::EnPreparation, StatutCommande::Prete, StatutCommande::Retiree],
            'recap' => $commandes->recap($service, $tickets),
            'produits' => Produit::enVente($service)->get(),
            'produitsEnRupture' => $enRupture,
            'options' => OptionCommande::query()->where('pians_id', $service->id)->where('actif', true)->orderBy('groupe')->orderBy('ordre')->orderBy('nom')->get(),
            'orange' => (int) Reglages::valeur('commandes.attente_orange_minutes'),
            'rouge' => (int) Reglages::valeur('commandes.attente_rouge_minutes'),
            'peutPrendre' => Auth::user()->aLaPermission(Permission::PrendreCommande, $service),
        ]);
    }

    /** @param  callable(Pians): mixed  $action */
    private function agir(callable $action): void
    {
        $service = $this->service();
        try {
            $action($service);
            $this->message = null;
        } catch (CommandeRefusee $e) {
            $this->signaler('erreur', $e->getMessage());
        }
    }

    private function commande(Pians $service, int $id): Commande
    {
        return Commande::query()->where('pians_id', $service->id)->findOrFail($id);
    }

    private function service(): Pians
    {
        $service = $this->barAutorise(Permission::Cuisine);
        $this->priseDeCommandes($service);

        return $service;
    }

    private function priseDeCommandes(Pians $service): ServiceCommandes
    {
        return ServiceCommandes::de($service) ?? abort(403, 'Ce service ne prend pas de commandes.');
    }

    private function signaler(string $type, string $texte): void
    {
        $this->message = ['type' => $type, 'texte' => $texte];
    }
}
