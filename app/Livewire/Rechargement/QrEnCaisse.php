<?php

namespace App\Livewire\Rechargement;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Annuaire\RecherchePg;
use App\Domaines\Argent\Montant;
use App\Domaines\Droits\ModeService;
use App\Domaines\Droits\Permission;
use App\Domaines\Pians\Pians;
use App\Domaines\Rechargement\CodeQr;
use App\Domaines\Rechargement\RechargementEnLigne;
use App\Domaines\Rechargement\RechargementRefuse;
use App\Domaines\Rechargement\RechargementsEnLigne;
use App\Domaines\Rechargement\StatutRechargementEnLigne;
use App\Domaines\Reglages\Reglages;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Recharger un client par QR code, depuis la caisse en mode service
 * (solution temporaire en attendant un terminal de paiement) : le serveur
 * choisit le client et le montant, la caisse affiche un QR code HelloAsso,
 * le client le scanne et paie sur son téléphone ; l'écran se met à jour tout
 * seul quand le paiement est confirmé et le compte crédité.
 * Logique : App\Domaines\Rechargement\RechargementsEnLigne.
 */
#[Title('Recharger par QR code')]
class QrEnCaisse extends Component
{
    /** Le client, s'il était déjà choisi dans la caisse. */
    #[Url(as: 'pg')]
    public ?int $clientId = null;

    public string $recherche = '';

    public string $montant = '';

    public ?string $erreur = null;

    /** Le paiement affiché (son uuid). */
    public ?string $paiement = null;

    /** Le bar du rôle choisi en mode service, si ce rôle permet d'y buquer (revérifié à chaque action). */
    private function bar(): Pians
    {
        $appartenance = app(ModeService::class)->actif(Auth::user());
        $bar = $appartenance ? app(ModeService::class)->bar($appartenance) : null;

        abort_unless(
            $bar && $bar->actif && in_array(Permission::Buquer->value, $appartenance->niveau->permissions, true),
            403,
            'Passe en mode service avec le rôle d’un bar où tu sers.',
        );

        return $bar;
    }

    private function enCours(): ?RechargementEnLigne
    {
        return $this->paiement
            ? RechargementEnLigne::query()->where('uuid', $this->paiement)->where('demande_par_pg_id', Auth::id())->first()
            : null;
    }

    public function choisirClient(int $id): void
    {
        $this->bar();
        $this->clientId = $id;
        $this->recherche = '';
    }

    public function changerClient(): void
    {
        $this->clientId = null;
    }

    public function choisir(int $centimes): void
    {
        $this->montant = number_format($centimes / 100, 2, ',', '');
    }

    public function afficher(RechargementsEnLigne $rechargements): void
    {
        $bar = $this->bar();
        $this->erreur = null;
        $client = $this->clientId ? Pg::find($this->clientId) : null;
        $centimes = Montant::lire($this->montant);

        if (! $client) {
            $this->erreur = 'Choisis d’abord le client.';

            return;
        }
        if ($centimes === null) {
            $this->erreur = 'Montant illisible (exemple : 20,00).';

            return;
        }

        try {
            $rechargement = $rechargements->demarrer($client, $centimes, RechargementEnLigne::ORIGINE_CAISSE, Auth::user(), $bar);
        } catch (RechargementRefuse $e) {
            $this->erreur = $e->getMessage();

            return;
        }

        $this->paiement = $rechargement->uuid;
    }

    /** Appelé toutes les quelques secondes pendant que le QR code est affiché. */
    public function verifier(RechargementsEnLigne $rechargements): void
    {
        $this->bar();
        $rechargement = $this->enCours();
        if ($rechargement && $rechargement->statut === StatutRechargementEnLigne::EnAttente) {
            $rechargements->verifier($rechargement);
        }
    }

    public function abandonner(RechargementsEnLigne $rechargements): void
    {
        $this->bar();
        if ($rechargement = $this->enCours()) {
            $rechargements->abandonner($rechargement, Auth::user());
        }
        $this->reset('paiement', 'montant');
    }

    public function nouveau(): void
    {
        $this->reset('paiement', 'montant', 'clientId', 'erreur');
    }

    public function render(RechargementsEnLigne $rechargements)
    {
        $bar = $this->bar();
        $client = $this->clientId ? Pg::find($this->clientId) : null;
        $enCours = $this->enCours();
        $min = (int) Reglages::valeur('rechargement.en_ligne_min_centimes');
        $max = (int) Reglages::valeur('rechargement.en_ligne_max_centimes');

        $resultats = collect();
        if (! $client && RecherchePg::assezLongue($this->recherche)) {
            $resultats = Pg::query()->whereNull('anonymise_le')->where('etat', '!=', EtatCompte::Archive->value)
                ->recherche($this->recherche)->orderBy('buque')->limit(5)->get();
        }

        return view('ecrans.rechargement.qr-en-caisse', [
            'bar' => $bar,
            'ouvert' => $rechargements->qrEnCaisseOuvert($bar),
            'client' => $client,
            'resultats' => $resultats,
            'enCours' => $enCours,
            'codeQr' => $enCours?->statut === StatutRechargementEnLigne::EnAttente && $enCours->lien_paiement ? CodeQr::svg($enCours->lien_paiement) : null,
            'minimum' => $min,
            'maximum' => $max,
            'suggestions' => array_values(array_filter([1000, 2000, 5000], fn (int $c) => $c >= $min && $c <= $max)),
        ]);
    }
}
