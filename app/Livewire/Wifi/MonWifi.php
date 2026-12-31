<?php

namespace App\Livewire\Wifi;

use App\Domaines\Wifi\PasserelleIndisponible;
use App\Domaines\Wifi\Wifi;
use App\Domaines\Wifi\WifiRefuse;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Mon Wi-Fi : associer son compte Wi-Fi IRESAM, voir son accès et ses
 * appareils, et les chiffres du réseau. Logique : App\Domaines\Wifi\Wifi.
 */
#[Title('Mon Wi-Fi')]
class MonWifi extends Component
{
    public string $identifiant = '';

    public string $motDePasse = '';

    /** @var array<string, string> noms saisis, par empreinte d'appareil */
    public array $noms = [];

    private const INDISPONIBLE = 'Le serveur Wi-Fi ne répond pas. Réessaie plus tard.';

    public function associer(Wifi $wifi): void
    {
        $motDePasse = $this->motDePasse;
        // Le mot de passe ne reste pas dans l'état du composant.
        $this->motDePasse = '';

        try {
            $wifi->associer(Auth::user(), $this->identifiant, $motDePasse);
        } catch (WifiRefuse $e) {
            session()->flash('erreur', $e->getMessage());

            return;
        } catch (PasserelleIndisponible) {
            session()->flash('erreur', self::INDISPONIBLE);

            return;
        }

        $this->identifiant = '';
        session()->flash('message', 'Compte Wi-Fi associé.');
    }

    public function dissocier(Wifi $wifi): void
    {
        $wifi->dissocier(Auth::user());
        $this->noms = [];
        session()->flash('message', 'Compte Wi-Fi dissocié.');
    }

    public function nommer(Wifi $wifi, string $empreinte): void
    {
        try {
            $wifi->nommer(Auth::user(), $empreinte, $this->noms[$empreinte] ?? '');
        } catch (WifiRefuse $e) {
            session()->flash('erreur', $e->getMessage());

            return;
        } catch (PasserelleIndisponible) {
            session()->flash('erreur', self::INDISPONIBLE);

            return;
        }

        session()->flash('message', 'Nom enregistré.');
    }

    public function render(Wifi $wifi)
    {
        $pg = Auth::user();
        $compte = $wifi->compteDe($pg);
        $etat = null;
        $indisponible = false;

        if ($compte) {
            try {
                $etat = $wifi->etat($pg);
            } catch (PasserelleIndisponible) {
                $indisponible = true;
            }
            foreach ($etat['appareils'] ?? [] as $appareil) {
                $this->noms[$appareil['empreinte']] ??= (string) $appareil['nom'];
            }
        }

        return view('ecrans.wifi.mon-wifi', [
            'compte' => $compte,
            'etat' => $etat,
            'indisponible' => $indisponible,
            'reseau' => $wifi->reseau(),
            'mesures' => $wifi->mesures(),
        ]);
    }
}
