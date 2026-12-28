<?php

namespace App\Livewire\Service;

use App\Domaines\Argent\Entite;
use App\Domaines\Boutique\Boutique;
use App\Domaines\Caisse\VenteHorsLigne;
use App\Domaines\Commandes\ServiceCommandes;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\ModeService;
use App\Domaines\Droits\Permission;
use App\Domaines\Pians\Pians;
use App\Domaines\Reglages\Modules;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Mode service (§ 2.2) : les outils du rôle choisi : caisse, gestion des
 * consos et stock du bar, panneau harpag's, trésorerie, administration.
 */
#[Title('Mode service')]
class Tableau extends Component
{
    public function render(ModeService $mode)
    {
        $appartenance = $mode->actif(Auth::user());

        if (! $appartenance) {
            $this->redirectRoute('accueil');

            return view('ecrans.service.tableau', ['appartenance' => null, 'permissions' => [], 'peutBuquer' => false, 'peutGererConsos' => false, 'peutGererStock' => false, 'peutVoirStats' => false, 'peutBuquerPourUnService' => false, 'peutVoirNegatss' => false, 'peutValiderListes' => false, 'peutExporterCompta' => false, 'peutVerifierJustificatifs' => false, 'peutUtiliserCarteBleue' => false, 'peutTraiterContestations' => false, 'peutVoirBuquagesDuService' => false, 'peutSoumettreListe' => false, 'peutRecharger' => false, 'peutBuquageLibre' => false, 'peutSecourir' => false, 'ventesARegler' => 0, 'outilsAdmin' => []]);
        }

        $permissions = Permission::depuisCodes($appartenance->niveau->permissions);
        $prendDesCommandes = $this->serviceDeCommandes($appartenance);

        return view('ecrans.service.tableau', [
            'appartenance' => $appartenance,
            'permissions' => $permissions,
            // La caisse en mode service : un rôle de bar avec la permission de buquer.
            'peutBuquer' => $appartenance->role->pians_id !== null && in_array(Permission::Buquer, $permissions, true),
            // Secours de la caisse : le rôle d'un bar qui buque, ou un trésorier.
            'peutSecourir' => ($appartenance->role->pians?->a_une_caisse === true && (in_array(Permission::Buquer, $permissions, true) || in_array(Permission::AnnulerHorsDelai, $permissions, true))) || ($appartenance->role->pians_id === null && in_array(Permission::Tresorerie, $permissions, true) && Pians::avecCaisse($appartenance->role->entite)->exists()),
            'ventesARegler' => $appartenance->role->pians_id !== null ? VenteHorsLigne::where('pians_id', $appartenance->role->pians_id)->where('statut', VenteHorsLigne::REFUSEE)->count() : 0,
            'peutGererConsos' => $appartenance->role->pians_id !== null && in_array(Permission::GererProduits, $permissions, true),
            // Le Repro : seulement le bar qui le vend (réglé dans admin/pians).
            'peutGererRepro' => $appartenance->role->pians?->repro === true && in_array(Permission::GererProduits, $permissions, true),
            'peutGererStock' => $appartenance->role->pians_id !== null && in_array(Permission::GererStock, $permissions, true),
            'peutVoirStats' => $appartenance->role->pians_id !== null && in_array(Permission::VoirStats, $permissions, true),
            // Le micromarché : le rôle de son pian's en libre-service, avec la gestion du stock.
            'peutSuivreMicromarche' => Modules::actif(Modules::MICROMARCHE) && $appartenance->role->pians?->libre_service === true && in_array(Permission::GererStock, $permissions, true),
            // Le panneau harpag's : un rôle lié à une entité (une série HA ou HMP).
            'peutGererBoutique' => Modules::actif(Modules::BOUTIQUE) && (Auth::user()->estAdminIresam() || ((($appartenance->role->pians_id === null && app(Boutique::class)->pians() !== null) || $appartenance->role->pians?->boutique === true) && in_array(Permission::GererBoutique, $permissions, true))),
            'peutBuquerPourUnService' => $appartenance->role->entite !== null && in_array(Permission::BuquerPourUnService, $permissions, true),
            'peutValiderListes' => $appartenance->role->entite !== null && in_array(Permission::ValiderListesHarpags, $permissions, true),
            // Côté bar : soumettre une liste de buquage aux harpag's.
            'peutSoumettreListe' => $appartenance->role->pians_id !== null && in_array(Permission::SoumettreListeBuquage, $permissions, true),
            // Les stocks, l'encours et les ventes de tous les bars de l'entité.
            'peutSuivreLesBars' => $appartenance->role->entite !== null && in_array(Permission::SuivreLesBars, $permissions, true),
            'peutExporterCompta' => $appartenance->role->entite !== null && in_array(Permission::ExporterCompta, $permissions, true),
            'peutVerifierJustificatifs' => $appartenance->role->entite !== null && in_array(Permission::VerifierJustificatifs, $permissions, true),
            'peutUtiliserCarteBleue' => $appartenance->role->entite === Entite::Asso && (in_array(Permission::DeclarerDepenseCb, $permissions, true) || in_array(Permission::GererCarteBleue, $permissions, true)),
            'peutTraiterContestations' => in_array(Permission::Tresorerie, $permissions, true),
            'peutVoirBuquagesDuService' => $appartenance->role->pians_id !== null && in_array(Permission::ContesterPourLeService, $permissions, true),
            // Recharger un compte à l'ancienne : l'écran choisit le compte selon le rôle.
            'peutRecharger' => in_array(Permission::RechargerALAncienne, $permissions, true) || in_array(Permission::ApproLiquideMp, $permissions, true),
            'peutBuquageLibre' => in_array(Permission::BuquageLibre, $permissions, true),
            'peutVoirNegatss' => $appartenance->role->entite !== null && in_array(Permission::VoirNegatss, $permissions, true),
            // Service de commandes (le burger) : le rôle d'un pian's qui prend des commandes.
            'peutPrendreCommande' => $prendDesCommandes && in_array(Permission::PrendreCommande, $permissions, true),
            'peutCuisine' => $prendDesCommandes && in_array(Permission::Cuisine, $permissions, true),
            'outilsAdmin' => in_array(Permission::AdminIresam, $permissions, true) ? $this->outilsAdmin() : [],
            'peutGererOptions' => $prendDesCommandes && in_array(Permission::GererProduits, $permissions, true),
        ]);
    }

    /**
     * Les écrans d'administration : un admin iresam les a tous sous la main
     * (chacun reste protégé par son propre droit, dans la route).
     *
     * @return list<array{route: string, libelle: string, icone: string, test: string}>
     */
    private function outilsAdmin(): array
    {
        $outils = [
            ['droit' => 'gerer-comptes', 'route' => 'admin.pg', 'libelle' => 'Comptes PG', 'icone' => 'users', 'test' => 'ouvrir-admin-pg'],
            ['droit' => 'gerer-comptes', 'route' => 'admin.groupes', 'libelle' => 'Groupes', 'icone' => 'user-group', 'test' => 'ouvrir-admin-groupes'],
            ['droit' => 'gerer-comptes', 'route' => 'admin.import-comptes', 'libelle' => 'Importer des comptes', 'icone' => 'arrow-up-tray', 'test' => 'ouvrir-admin-import'],
            ['droit' => 'gerer-comptes', 'route' => 'admin.demandes-effacement', 'libelle' => 'Demandes d’effacement', 'icone' => 'shield-exclamation', 'test' => 'ouvrir-admin-effacement'],
            ['droit' => 'admin-iresam', 'route' => 'admin.roles', 'libelle' => 'Rôles', 'icone' => 'shield-check', 'test' => 'ouvrir-admin-roles'],
            ['droit' => 'admin-iresam', 'route' => 'admin.pians', 'libelle' => 'Bars et caisses', 'icone' => 'building-storefront', 'test' => 'ouvrir-admin-pians'],
            ['droit' => 'reglages-avances', 'route' => 'admin.reglages', 'libelle' => 'Réglages du site', 'icone' => 'adjustments-horizontal', 'test' => 'ouvrir-admin-reglages'],
            ['droit' => 'imposer-sans-alcool', 'route' => 'sans-alcool', 'libelle' => 'Sans alcool', 'icone' => 'no-symbol', 'test' => 'ouvrir-admin-sans-alcool'],
            ['droit' => 'gerer-annonces', 'route' => 'annonces.gestion', 'libelle' => 'Gérer les annonces', 'icone' => 'megaphone', 'test' => 'ouvrir-admin-annonces'],
            ['droit' => 'gerer-sondages', 'route' => 'sondages.gestion', 'libelle' => 'Gérer les sondages', 'icone' => 'chart-pie', 'test' => 'ouvrir-admin-sondages', 'module' => Modules::SONDAGES],
        ];

        return array_values(array_map(
            fn (array $o) => ['route' => $o['route'], 'libelle' => $o['libelle'], 'icone' => $o['icone'], 'test' => $o['test']],
            array_filter($outils, fn (array $o) => Gate::allows($o['droit']) && (! isset($o['module']) || Modules::actif($o['module']))),
        ));
    }

    /** Le rôle est-il celui d'un pian's qui prend des commandes (§ 5) ? */
    private function serviceDeCommandes(MembreRole $appartenance): bool
    {
        return Modules::actif(Modules::COMMANDES) && $appartenance->role->pians_id !== null && ServiceCommandes::where('pians_id', $appartenance->role->pians_id)->exists();
    }
}
