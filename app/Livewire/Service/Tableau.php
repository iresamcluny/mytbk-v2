<?php

namespace App\Livewire\Service;

use App\Domaines\Argent\Entite;
use App\Domaines\Commandes\ServiceCommandes;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\ModeService;
use App\Domaines\Droits\Permission;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Mode service (§ 2.2) : les outils du rôle choisi : caisse, gestion des
 * consos et stock du bar ; le panneau harpag's, la trésorerie… arrivent ensuite.
 */
#[Title('Mode service')]
class Tableau extends Component
{
    public function render(ModeService $mode)
    {
        $appartenance = $mode->actif(Auth::user());

        if (! $appartenance) {
            $this->redirectRoute('accueil');

            return view('ecrans.service.tableau', ['appartenance' => null, 'permissions' => [], 'peutBuquer' => false, 'peutGererConsos' => false, 'peutGererStock' => false, 'peutVoirStats' => false, 'peutBuquerPourUnService' => false, 'peutVoirNegatss' => false, 'peutValiderListes' => false, 'peutExporterCompta' => false, 'peutVerifierJustificatifs' => false, 'peutUtiliserCarteBleue' => false, 'peutTraiterContestations' => false, 'peutVoirBuquagesDuService' => false, 'peutSoumettreListe' => false]);
        }

        $permissions = Permission::depuisCodes($appartenance->niveau->permissions);

        return view('ecrans.service.tableau', [
            'appartenance' => $appartenance,
            'permissions' => $permissions,
            // La caisse en mode service : un rôle de bar avec la permission de buquer.
            'peutBuquer' => $appartenance->role->pians_id !== null && in_array(Permission::Buquer, $permissions, true),
            'peutGererConsos' => $appartenance->role->pians_id !== null && in_array(Permission::GererProduits, $permissions, true),
            'peutGererStock' => $appartenance->role->pians_id !== null && in_array(Permission::GererStock, $permissions, true),
            'peutVoirStats' => $appartenance->role->pians_id !== null && in_array(Permission::VoirStats, $permissions, true),
            // Le micromarché : le rôle de son pian's en libre-service, avec la gestion du stock.
            'peutSuivreMicromarche' => $appartenance->role->pians?->libre_service === true && in_array(Permission::GererStock, $permissions, true),
            // Le panneau harpag's : un rôle lié à une entité (une série HA ou HMP).
            'peutBuquerPourUnService' => $appartenance->role->entite !== null && in_array(Permission::BuquerPourUnService, $permissions, true),
            'peutValiderListes' => $appartenance->role->entite !== null && in_array(Permission::ValiderListesHarpags, $permissions, true),
            // Côté bar : soumettre une liste de buquage aux harpag's.
            'peutSoumettreListe' => $appartenance->role->pians_id !== null && in_array(Permission::SoumettreListeBuquage, $permissions, true),
            'peutExporterCompta' => $appartenance->role->entite !== null && in_array(Permission::ExporterCompta, $permissions, true),
            'peutVerifierJustificatifs' => $appartenance->role->entite !== null && in_array(Permission::VerifierJustificatifs, $permissions, true),
            'peutUtiliserCarteBleue' => $appartenance->role->entite === Entite::Asso && (in_array(Permission::DeclarerDepenseCb, $permissions, true) || in_array(Permission::GererCarteBleue, $permissions, true)),
            'peutTraiterContestations' => in_array(Permission::Tresorerie, $permissions, true),
            'peutVoirBuquagesDuService' => $appartenance->role->pians_id !== null && in_array(Permission::ContesterPourLeService, $permissions, true),
            'peutVoirNegatss' => $appartenance->role->entite !== null && in_array(Permission::VoirNegatss, $permissions, true),
            // Service de commandes (le burger) : le rôle d'un pian's qui prend des commandes.
            'peutPrendreCommande' => $this->serviceDeCommandes($appartenance) && in_array(Permission::PrendreCommande, $permissions, true),
            'peutCuisine' => $this->serviceDeCommandes($appartenance) && in_array(Permission::Cuisine, $permissions, true),
            'peutGererOptions' => $this->serviceDeCommandes($appartenance) && in_array(Permission::GererProduits, $permissions, true),
        ]);
    }

    /** Le rôle est-il celui d'un pian's qui prend des commandes (§ 5) ? */
    private function serviceDeCommandes(MembreRole $appartenance): bool
    {
        return $appartenance->role->pians_id !== null && ServiceCommandes::where('pians_id', $appartenance->role->pians_id)->exists();
    }
}
