<?php

namespace App\Livewire\Mytbk;

use App\Domaines\Alcoolemie\ProfilCorporel;
use App\Domaines\Alcoolemie\ProfilRefuse;
use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\GestionComptes;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Annuaire\SansAlcool;
use App\Domaines\Annuaire\SansAlcoolRefuse;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Reglages\Reglages;
use App\Livewire\SansAlcool\ChoisitUnePersonneDeConfiance;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Mon compte : infos, mode absence (compte 1 et compte 2, séparément),
 * se mettre « sans alcool » (§ 2.6), se bloquer (§ 2.5).
 *
 * Le mode absence se met et s'enlève par le PG lui-même. « Sans alcool » et
 * le blocage (ZK) sont à sens unique : pour revenir en arrière, on passe par
 * un admin iresam. Pour « sans alcool », le PG choisit une durée et peut
 * désigner une personne de confiance, qui le lève (et qui voit ici ceux
 * qui l'ont désignée).
 */
#[Title('Mon compte')]
class MonCompte extends Component
{
    use ChoisitUnePersonneDeConfiance;

    public int $dureeJours = 0;

    public ?string $erreurSansAlcool = null;

    /** Poids (kg) et sexe, facultatifs, pour l'alcoolémie estimée. */
    public ?string $poids = null;

    public string $sexe = '';

    public ?string $erreurProfil = null;

    /** Préférences de la caisse (pour ceux qui servent). */
    public bool $commeDHabitude = true;

    public bool $enCeMoment = false;

    public function mount(): void
    {
        $this->dureeJours = (int) Reglages::valeur('sans_alcool.duree_min_jours');
        $this->poids = Auth::user()->poids_kg === null ? null : (string) Auth::user()->poids_kg;
        $this->sexe = (string) Auth::user()->sexe;
        $this->commeDHabitude = (bool) Auth::user()->caisse_comme_d_habitude;
        $this->enCeMoment = (bool) Auth::user()->caisse_en_ce_moment;
    }

    /** Montrer ou cacher « Comme d'habitude » et « En ce moment » en caisse (mode service). */
    public function enregistrerPreferencesCaisse(): void
    {
        $pg = Auth::user();
        abort_unless($pg->aAccesCaisse(), 403);

        $pg->forceFill(['caisse_comme_d_habitude' => $this->commeDHabitude, 'caisse_en_ce_moment' => $this->enCeMoment])->save();

        session()->flash('message', 'Tes préférences de caisse sont enregistrées.');
    }


    public function enregistrerProfil(ProfilCorporel $profil): void
    {
        $this->erreurProfil = null;
        $poids = trim((string) $this->poids);

        if ($poids !== '' && ! ctype_digit($poids)) {
            $this->erreurProfil = 'Le poids s’écrit en kilos, sans virgule (exemple : 68).';

            return;
        }

        try {
            $profil->enregistrer(Auth::user(), $poids === '' ? null : (int) $poids, $this->sexe === '' ? null : $this->sexe);
        } catch (ProfilRefuse $e) {
            $this->erreurProfil = $e->getMessage();

            return;
        }

        session()->flash('message', 'Tes informations pour l’alcoolémie estimée sont enregistrées.');
    }

    public function effacerProfil(ProfilCorporel $profil): void
    {
        $profil->effacer(Auth::user());
        $this->poids = null;
        $this->sexe = '';
        $this->erreurProfil = null;

        session()->flash('message', 'Ton poids et ton sexe sont effacés. Le calcul utilise de nouveau des valeurs moyennes.');
    }

    public function changerModeAbsence(int $entite, bool $actif, GestionComptes $comptes): void
    {
        $entite = Entite::from($entite);
        $comptes->changerModeAbsence(Auth::user(), $entite, $actif);

        session()->flash('message', $actif
            ? "Mode absence activé : plus aucun débit sur ton compte {$entite->libelle()}."
            : "Mode absence désactivé : ton compte {$entite->libelle()} peut de nouveau être débité.");
    }

    public function passerSansAlcool(SansAlcool $sansAlcool): void
    {
        $this->erreurSansAlcool = null;

        try {
            $sansAlcool->passerSoiMeme(Auth::user(), $this->dureeJours, $this->confiance());
        } catch (SansAlcoolRefuse $e) {
            $this->erreurSansAlcool = $e->getMessage();

            return;
        }

        $this->retirerConfiance();
        session()->flash('message', "Ton compte est « sans alcool » pour {$this->dureeJours} jours.");
    }

    /** La personne de confiance lève le « sans alcool » de quelqu'un qui l'a désignée. */
    public function leverPour(int $pgId, SansAlcool $sansAlcool): void
    {
        try {
            $sansAlcool->lever(Pg::findOrFail($pgId), Auth::user());
        } catch (SansAlcoolRefuse $e) {
            $this->erreurSansAlcool = $e->getMessage();

            return;
        }

        session()->flash('message', 'Le « sans alcool » est levé.');
    }

    public function seBloquer(GestionComptes $comptes): void
    {
        $comptes->seBloquer(Auth::user());
        session()->flash('message', 'Ton compte est bloqué. Pour le débloquer, contacte l’I-Resam.');
    }

    public function render(Journal $journal, SansAlcool $sansAlcool, ProfilCorporel $profil)
    {
        $pg = Auth::user()->fresh();

        $absences = [];
        foreach (Entite::cases() as $entite) {
            if ($journal->aUnCompte($entite, $pg->id)) {
                $absences[] = ['entite' => $entite, 'actif' => $journal->enModeAbsence($entite, $pg->id)];
            }
        }

        return view('ecrans.mytbk.mon-compte', [
            'pg' => $pg,
            'accesCaisse' => $pg->aAccesCaisse(),
            'bloque' => $pg->etat === EtatCompte::Bloque,
            'absences' => $absences,
            'confiance' => $this->confiance(),
            'resultatsConfiance' => $this->resultatsConfiance($pg->id),
            'proteges' => $sansAlcool->proteges($pg),
            'profilProchainChangement' => $profil->prochainChangement($pg),
            'profilBornes' => ['min' => Reglages::valeur('alcoolemie.poids_min_kg'), 'max' => Reglages::valeur('alcoolemie.poids_max_kg')],
            'duree' => ['min' => Reglages::valeur('sans_alcool.duree_min_jours'), 'max' => Reglages::valeur('sans_alcool.duree_max_jours')],
        ]);
    }
}
