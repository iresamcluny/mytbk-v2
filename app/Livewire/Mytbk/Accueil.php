<?php

namespace App\Livewire\Mytbk;

use App\Domaines\Accueil\PersonnalisationAccueil;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\EnvoisEntrePg;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Argent\TotalConsomme;
use App\Domaines\CarteBleue\CarteBleue;
use App\Domaines\Exances\CalendrierExances;
use App\Domaines\Pians\Pians;
use App\Domaines\Rechargement\RechargementsEnLigne;
use App\Domaines\Reglages\Reglages;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Accueil MyTBK côté PG (§ 7.2) : soldes, total consommé depuis la refonte,
 * derniers mouvements, calendrier des exances, et accès au mode service si le
 * PG a des rôles.
 */
#[Title('Accueil')]
class Accueil extends Component
{
    /**
     * « tout », ou une source de mouvements « <entité>-<bar> » (1-3 = compte
     * Asso, bar numéro 3 ; 2-0 = compte MP sans bar) : filtre de la liste.
     */
    public string $filtre = 'tout';

    /** « Afficher plus » : 5 mouvements par défaut, 15 au plus. */
    public bool $deplie = false;

    public function filtrer(string $filtre): void
    {
        $this->filtre = $filtre === 'tout' || preg_match('/^[12]-\d+$/', $filtre) === 1 ? $filtre : 'tout';
    }

    public function afficherPlus(): void
    {
        $this->deplie = true;
    }

    public function render(Journal $journal, TotalConsomme $totalConsomme, CalendrierExances $exances, PersonnalisationAccueil $perso)
    {
        $pg = Auth::user();

        // Les deux comptes sont toujours affichés, même celui que le PG n'a
        // pas encore : sinon on croit à un oubli.
        $comptes = [];
        $mouvements = collect();
        $sources = [];
        foreach (Entite::cases() as $entite) {
            $solde = $journal->solde($entite, $pg->id);
            $comptes[] = [
                'entite' => $entite,
                'solde' => $solde,
                'consomme' => $solde === null ? null : $totalConsomme->duPg($entite, $pg->id),
                'absence' => $solde !== null && $journal->enModeAbsence($entite, $pg->id),
            ];
            if ($solde === null) {
                continue;
            }

            // Les sources de ses mouvements : un bouton de filtre par bar ou service.
            foreach (Mouvement::de($entite)->where('pg_id', $pg->id)->distinct()->pluck('pians_id') as $piansId) {
                $sources[] = ['cle' => $entite->value.'-'.(int) $piansId, 'entite' => $entite, 'pians_id' => $piansId];
            }

            $requete = Mouvement::de($entite)->where('pg_id', $pg->id)->latest('id')->limit(15);
            if ($this->filtre !== 'tout') {
                [$e, $p] = array_map('intval', explode('-', $this->filtre));
                if ($e !== $entite->value) {
                    continue;
                }
                $p === 0 ? $requete->whereNull('pians_id') : $requete->where('pians_id', $p);
            }
            $mouvements = $mouvements->concat($requete->get());
        }
        // Les bars sont dans la base principale, même pour un mouvement du compte MP :
        // on va les chercher à part (la relation Eloquent partirait dans la base MP).
        $noms = Pians::whereIn('id', collect($sources)->pluck('pians_id')->filter()->unique())->pluck('nom', 'id');
        $sources = collect($sources)
            ->map(fn (array $s) => $s + ['libelle' => $s['pians_id'] ? ($noms[$s['pians_id']] ?? $s['entite']->libelle()) : $s['entite']->libelle()])
            ->sortBy('libelle', SORT_NATURAL | SORT_FLAG_CASE)->values();
        // Les deux journaux mélangés, du plus récent au plus ancien.
        $mouvements = $mouvements->sortByDesc(fn (Mouvement $m) => $m->effectue_le->getTimestamp() * 1000000 + $m->id)->take(15)->values();

        return view('ecrans.mytbk.accueil', [
            'pg' => $pg,
            'raccourcis' => $perso->aAfficher($pg),
            'dispositionRaccourcis' => $perso->disposition($pg),
            'voir' => collect(array_keys(PersonnalisationAccueil::BLOCS))->mapWithKeys(fn (string $bloc) => [$bloc => $perso->blocVisible($pg, $bloc)])->all(),
            'comptes' => $comptes,
            'mouvements' => $mouvements,
            'sources' => $sources,
            'nomsDesBars' => $noms,
            // « Envoi à … » / « Reçu de … » : les mouvements d'envoi ne nomment personne.
            'libellesEnvois' => app(EnvoisEntrePg::class)->libelles($mouvements),
            'envoisOuverts' => app(EnvoisEntrePg::class)->ouvert(),
            // « Recharger mon compte » : affiché dès que le rechargement en ligne est ouvert
            // et que le PG a un compte Asso ; grisé au-dessus du seuil réglé.
            'rechargerOuvert' => $comptes[0]['solde'] !== null && app(RechargementsEnLigne::class)->ouvert(),
            'rechargerActif' => $comptes[0]['solde'] !== null && app(RechargementsEnLigne::class)->boutonAccueilActif($comptes[0]['solde']),
            'seuilRecharger' => (int) Reglages::valeur('rechargement.bouton_accueil_max_centimes'),
            'exances' => $exances->duJour(),
            'roles' => $pg->rolesPourModeService(),
            'aLaCarte' => app(CarteBleue::class)->detient($pg),
            'retourAttendu' => app(CarteBleue::class)->retourEnAttente($pg),
        ]);
    }
}
