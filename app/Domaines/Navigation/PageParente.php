<?php

namespace App\Domaines\Navigation;

use App\Domaines\Droits\ModeService;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as Itineraire;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Throwable;

/**
 * Le « Retour » d'une page mène à sa page PARENTE (la couche du dessus),
 * jamais à la page précédente de l'historique : après un envoi de formulaire,
 * « précédent » ramènerait sur le formulaire déjà envoyé.
 *
 * Une page = une ligne de TABLE : nom de la route => [route parente, libellé
 * de la parente, paramètres de la route à reprendre]. Une page absente de la
 * table remonte à l'accueil, et un test refuse qu'une page de l'application
 * soit oubliée.
 */
final class PageParente
{
    /** @var array<string, array{0: string, 1: string, 2?: list<string>}> */
    public const TABLE = [
        // Côté PG : tout remonte à l'accueil.
        'mon-pin' => ['accueil', 'Accueil'],
        'contestations' => ['accueil', 'Accueil'],
        'commandes.mes' => ['accueil', 'Accueil'],
        'annuaire' => ['accueil', 'Accueil'],
        'aide' => ['accueil', 'Accueil'],
        'aide.installer' => ['accueil', 'Accueil'],
        'propositions' => ['accueil', 'Accueil'],
        'recharger' => ['accueil', 'Accueil'],
        'micromarche' => ['accueil', 'Accueil'],
        'envoyer' => ['recharger', 'Recharger mon compte'],
        'boutique' => ['accueil', 'Accueil'],
        'wifi' => ['accueil', 'Accueil'],
        'tuysse' => ['accueil', 'Accueil'],
        'qveur' => ['accueil', 'Accueil'],
        'qveur.biaude' => ['qveur', 'Ressources'],
        'qveur.biaude.vue' => ['qveur.biaude', 'Ma Biaude'],
        'qveur.zagrisoscope' => ['qveur.biaude', 'Ma Biaude'],
        'qveur.zagrisoscope.comparer' => ['qveur.zagrisoscope', 'Zagrisoscope'],
        'qveur.signature' => ['qveur', 'Ressources'],
        'amphis' => ['accueil', 'Accueil'],
        'sondages' => ['accueil', 'Accueil'],
        'annonces' => ['accueil', 'Accueil'],
        'sans-alcool' => ['accueil', 'Accueil'],

        // Mon compte et ses sous-pages.
        'settings.compte' => ['accueil', 'Accueil'],
        'settings.donnees' => ['settings.compte', 'Mon compte'],
        'settings.password' => ['settings.compte', 'Mon compte'],
        'settings.email.confirmer' => ['settings.compte', 'Mon compte'],
        'settings.appearance' => ['settings.compte', 'Mon compte'],
        'settings.accueil' => ['settings.compte', 'Mon compte'],

        // Amphis.
        'amphis.mes-reservations' => ['amphis', 'Amphis'],

        // Sondages.
        'sondages.voir' => ['sondages', 'Sondages'],
        'sondages.gestion' => ['sondages', 'Sondages'],
        'sondages.nouveau' => ['sondages.gestion', 'Gestion des sondages'],
        'sondages.modifier' => ['sondages.gestion', 'Gestion des sondages'],
        'sondages.gerer' => ['sondages.gestion', 'Gestion des sondages'],

        // Annonces (la page « à lire » est celle de la connexion : pas de bouton Retour, mais le test l'exige).
        'annonces.a-lire' => ['accueil', 'Accueil'],
        'annonces.gestion' => ['annonces', 'Annonces'],
        'annonces.nouvelle' => ['annonces.gestion', 'Gestion des annonces'],
        'annonces.modifier' => ['annonces.gestion', 'Gestion des annonces'],

        // Mode service : le tableau des outils du rôle, puis chaque outil.
        'service.tableau' => ['accueil', 'Accueil'],
        'service.caisse' => ['service.tableau', 'Outils'],
        'service.recharger-qr' => ['service.caisse', 'Caisse'],
        'service.secours' => ['service.tableau', 'Outils'],
        'service.secours.fiche' => ['service.secours', 'Secours'],
        'service.payer-qr' => ['service.caisse', 'Caisse'],
        'service.consos' => ['service.tableau', 'Outils'],
        'service.repro' => ['service.tableau', 'Outils'],
        'service.stats' => ['service.tableau', 'Outils'],
        'service.stock' => ['service.tableau', 'Outils'],
        'service.stock.reception' => ['service.stock', 'Stock'],
        'service.stock.inventaire' => ['service.stock', 'Stock'],
        'service.commandes.prise' => ['service.tableau', 'Outils'],
        'service.commandes.cuisine' => ['service.tableau', 'Outils'],
        'service.commandes.options' => ['service.tableau', 'Outils'],
        'service.commandes.bilan' => ['service.commandes.cuisine', 'Cuisine'],
        'service.boutique' => ['service.tableau', 'Outils'],
        'service.boutique.catalogue' => ['service.boutique', 'Commandes de l’e-boutique'],
        'service.micromarche' => ['service.tableau', 'Outils'],
        'service.micromarche.codes' => ['service.micromarche', 'Suivi du micromarché'],
        'service.negatss' => ['service.tableau', 'Outils'],
        'service.recharger' => ['service.tableau', 'Outils'],
        'service.buquage-libre' => ['service.tableau', 'Outils'],
        'service.comptes' => ['service.tableau', 'Outils'],
        'service.comptes.historique' => ['service.comptes', 'Comptes'],
        'service.envois' => ['service.tableau', 'Outils'],
        'service.buquer-service' => ['service.tableau', 'Outils'],
        'service.listes-a-valider' => ['service.tableau', 'Outils'],
        'service.liste-nouvelle' => ['service.tableau', 'Outils'],
        'service.justificatifs' => ['service.tableau', 'Outils'],
        'service.suivi-bars' => ['service.tableau', 'Outils'],
        'service.exports-compta' => ['service.tableau', 'Outils'],
        'service.contestations' => ['service.tableau', 'Outils'],
        'service.buquages-du-service' => ['service.tableau', 'Outils'],
        'service.carte-bleue' => ['service.tableau', 'Outils'],
        'service.carte-bleue.releve' => ['service.carte-bleue', 'Carte bleue'],
        'service.carte-bleue.budgets' => ['service.carte-bleue', 'Carte bleue'],
        'service.amphis' => ['service.tableau', 'Outils'],
        'service.amphis.plage' => ['service.amphis', 'Gérer les amphis'],
        'service.amphis.projection' => ['service.amphis.plage', 'Plage', ['plage']],

        // Administration.
        'admin.pg' => ['accueil', 'Accueil'],
        'admin.pg.fiche' => ['admin.pg', 'Comptes PG'],
        'admin.groupes' => ['accueil', 'Accueil'],
        'admin.import-comptes' => ['accueil', 'Accueil'],
        'admin.demandes-effacement' => ['accueil', 'Accueil'],
        'admin.roles' => ['accueil', 'Accueil'],
        'admin.pians' => ['accueil', 'Accueil'],
        'admin.reglages' => ['accueil', 'Accueil'],
        'admin.usage' => ['accueil', 'Accueil'],
        'admin.biaude' => ['accueil', 'Accueil'],
        // « roles.gestion » dépend de la personne : voir pour().
    ];

    /**
     * La page parente de la page affichée : ['url' => …, 'libelle' => …],
     * ou null à l'accueil (il n'y a rien au-dessus).
     *
     * @return array{url: string, libelle: string}|null
     */
    public static function pour(Request $request): ?array
    {
        $route = self::routeAffichee($request);
        $nom = $route?->getName();

        if ($nom === 'accueil') {
            return null;
        }

        // Le chef² d'un rôle y arrive depuis ses outils, l'admin (ou « Gérer les rôles ») depuis la liste des rôles.
        if ($nom === 'roles.gestion') {
            if (Gate::allows('gerer-roles')) {
                return ['url' => route('admin.roles'), 'libelle' => 'Rôles'];
            }

            // Un rôle sans mode service se gère depuis le mode PG.
            return app(ModeService::class)->estEnModeService()
                ? ['url' => route('service.tableau'), 'libelle' => 'Outils']
                : ['url' => route('accueil'), 'libelle' => 'Accueil'];
        }

        // Celui qui a créé un sondage le suit encore après avoir perdu son rôle, mais la liste de gestion lui est fermée.
        if ($nom === 'sondages.gerer' && $request->user() && ! Gate::allows('gerer-sondages')) {
            return ['url' => route('sondages'), 'libelle' => 'Sondages'];
        }

        [$parent, $libelle, $reprises] = (self::TABLE[$nom ?? ''] ?? ['accueil', 'Accueil']) + [2 => []];

        $parametres = array_intersect_key($route?->parameters() ?? [], array_flip($reprises));

        return ['url' => route($parent, $parametres), 'libelle' => $libelle];
    }

    /**
     * La route de la page affichée. Quand un écran se rafraîchit (clic,
     * mise à jour automatique), la requête est celle de Livewire : on
     * retrouve alors la route de la page d'origine, sinon le bouton
     * changerait de destination après chaque clic.
     */
    private static function routeAffichee(Request $request): ?Itineraire
    {
        if (! Livewire::isLivewireRequest()) {
            return $request->route();
        }

        try {
            return Route::getRoutes()->match(Request::create(Livewire::originalPath(), 'GET'));
        } catch (Throwable) {
            return null;
        }
    }
}
