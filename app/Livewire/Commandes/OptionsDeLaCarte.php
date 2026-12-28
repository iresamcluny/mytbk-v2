<?php

namespace App\Livewire\Commandes;

use App\Domaines\Commandes\CommandeRefusee;
use App\Domaines\Commandes\OptionCommande;
use App\Domaines\Commandes\OptionsDeCarte;
use App\Domaines\Commandes\ServiceCommandes;
use App\Domaines\Droits\Permission;
use App\Domaines\Pians\Pians;
use App\Livewire\Service\BarDuModeService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Les options de la carte (« sans oignon », « + bacon »), pour celui qui
 * gère la carte du service (§ 5). Les burgers eux-mêmes sont les consos du
 * service : « Consos et tuiles ». Logique : App\Domaines\Commandes\OptionsDeCarte.
 */
#[Title('Options de la carte')]
class OptionsDeLaCarte extends Component
{
    use BarDuModeService;

    public ?int $optionEditee = null;

    public bool $formulaire = false;

    public string $nom = '';

    public string $groupe = '';

    public string $supplement = '';

    public ?string $erreur = null;

    /** La dernière option masquée, pour le bouton « Annuler ». */
    public ?int $derniereMasquee = null;

    public function nouvelle(): void
    {
        $this->service();
        $this->reset('optionEditee', 'nom', 'groupe', 'supplement', 'erreur');
        $this->formulaire = true;
        $this->dispatch('montrer', cible: 'formulaire-option');
    }

    public function editer(int $id): void
    {
        $option = OptionCommande::query()->where('pians_id', $this->service()->id)->findOrFail($id);
        $this->optionEditee = $option->id;
        $this->nom = $option->nom;
        $this->groupe = (string) $option->groupe;
        $this->supplement = $option->supplement_centimes > 0 ? number_format($option->supplement_centimes / 100, 2, ',', '') : '';
        $this->erreur = null;
        $this->formulaire = true;
        $this->dispatch('montrer', cible: 'formulaire-option');
    }

    public function fermer(): void
    {
        $this->reset('formulaire', 'optionEditee', 'nom', 'groupe', 'supplement', 'erreur');
    }

    public function enregistrer(OptionsDeCarte $options): void
    {
        $service = $this->service();
        $option = $this->optionEditee ? OptionCommande::query()->where('pians_id', $service->id)->findOrFail($this->optionEditee) : null;

        try {
            $options->enregistrer($service, Auth::user(), $this->nom, $this->groupe, $this->supplement, $option);
        } catch (CommandeRefusee $e) {
            $this->erreur = $e->getMessage();

            return;
        }

        session()->flash('message', $option ? 'Option modifiée.' : 'Option ajoutée.');
        $this->derniereMasquee = null;
        $this->fermer();
    }

    public function masquer(int $id, OptionsDeCarte $options): void
    {
        $service = $this->service();
        $options->masquer($service, Auth::user(), OptionCommande::query()->where('pians_id', $service->id)->findOrFail($id), true);
        $this->derniereMasquee = $id;
        session()->flash('message', 'Option masquée : elle n’est plus proposée.');
    }

    public function reafficher(int $id, OptionsDeCarte $options): void
    {
        $service = $this->service();
        $options->masquer($service, Auth::user(), OptionCommande::query()->where('pians_id', $service->id)->findOrFail($id), false);
        $this->derniereMasquee = null;
        session()->flash('message', 'Option réaffichée.');
    }

    public function deplacer(int $id, int $sens, OptionsDeCarte $options): void
    {
        $service = $this->service();
        $options->deplacer($service, Auth::user(), OptionCommande::query()->where('pians_id', $service->id)->findOrFail($id), $sens);
    }

    public function render(OptionsDeCarte $options)
    {
        $service = $this->service();

        return view('ecrans.commandes.options', [
            'service' => $service,
            'paquets' => $options->toutes($service)->groupBy(fn (OptionCommande $o) => $o->groupe ?? 'Sans titre'),
        ]);
    }

    private function service(): Pians
    {
        $service = $this->barAutorise(Permission::GererProduits);
        abort_unless(ServiceCommandes::de($service), 403, 'Ce service ne prend pas de commandes.');

        return $service;
    }
}
