<?php

namespace App\Http\Controllers;

use App\Domaines\Amphis\Horloge;
use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Caisse\Caisse;
use App\Domaines\Caisse\EnrolementCaisse;
use App\Domaines\Caisse\HorsLigne;
use App\Domaines\Droits\Permission;
use App\Domaines\Pians\Pians;
use App\Domaines\Reglages\Reglages;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * Ce que la caisse échange avec le serveur en dehors de l'écran Livewire, pour
 * le mode hors ligne : la copie des comptes, puis l'envoi des ventes gardées.
 * Après une coupure l'écran Livewire peut être périmé ; ces deux adresses, non.
 *
 * Deux façons d'y avoir droit : le PC enregistré comme caisse (cookie), ou un
 * serveur connecté qui peut buquer pour le bar demandé (mode service).
 */
class CaisseHorsLigneController extends Controller
{
    public function donnees(Request $request, HorsLigne $horsLigne): JsonResponse
    {
        [$bar, $caisse] = $this->contexte($request);

        return response()->json([
            'actif' => HorsLigne::actif(),
            'csrf' => csrf_token(),
            'plafond' => (int) Reglages::valeur('caisse.hors_ligne_plafond_centimes'),
            'copieHeures' => (int) Reglages::valeur('caisse.hors_ligne_copie_heures'),
            'maximum' => (int) Reglages::valeur('caisse.montant_max_centimes'),
            'fuseau' => Horloge::fuseau(),
            // En mode service, c'est la personne connectée qui sert ; au PC du bar, c'est le PIN qui le dit.
            'serveur' => $caisse ? null : $horsLigne->jetonServeur($request->user(), $bar),
            'comptes' => HorsLigne::actif() ? $horsLigne->annuaire($bar) : [],
        ])->header('Cache-Control', 'no-store');
    }

    public function envoyer(Request $request, HorsLigne $horsLigne): JsonResponse
    {
        [$bar, $caisse] = $this->contexte($request);

        $donnees = $request->validate([
            'ventes' => ['required', 'array', 'max:50'],
            'ventes.*.uuid' => ['required', 'uuid'],
            'ventes.*.client' => ['required', 'integer'],
            'ventes.*.panier' => ['required', 'array', 'max:100'],
            'ventes.*.le' => ['nullable', 'string', 'max:40'],
            'ventes.*.serveur' => ['nullable', 'string', 'max:2000'],
        ]);

        $resultats = [];
        foreach ($donnees['ventes'] as $vente) {
            try {
                $le = isset($vente['le']) ? CarbonImmutable::parse($vente['le']) : null;
            } catch (Throwable) {
                $le = null;
            }

            $serveur = $horsLigne->serveurDuJeton($vente['serveur'] ?? null, $bar) ?? ($caisse ? null : $request->user());

            $resultats[] = ['uuid' => $vente['uuid']] + $horsLigne->enregistrer(
                $vente['uuid'], $bar, $caisse, (int) $vente['client'], $vente['panier'], $le, $serveur,
            );
        }

        return response()->json(['resultats' => $resultats]);
    }

    /** @return array{0: Pians, 1: ?Caisse} */
    private function contexte(Request $request): array
    {
        if ($request->boolean('poste')) {
            $caisse = app(EnrolementCaisse::class)->caisseDuJeton($request->cookie(EnrolementCaisse::COOKIE));
            abort_unless($caisse instanceof Caisse && $caisse->pians_id === $request->integer('bar'), 403);

            return [$caisse->pians, $caisse];
        }

        /** @var ?Pg $pg */
        $pg = $request->user();
        abort_unless($pg !== null, 401);

        $bar = Pians::findOrFail($request->integer('bar'));
        abort_unless($pg->etat === EtatCompte::Actif && $bar->actif && $pg->aLaPermission(Permission::Buquer, $bar), 403);

        return [$bar, null];
    }
}
