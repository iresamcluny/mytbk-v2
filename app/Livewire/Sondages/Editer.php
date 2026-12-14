<?php

namespace App\Livewire\Sondages;

use App\Domaines\Annuaire\Groupe;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Droits\Role;
use App\Domaines\Sondages\Sondage;
use App\Domaines\Sondages\SondageRefuse;
use App\Domaines\Sondages\Sondages;
use App\Domaines\Sondages\StatutSondage;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Écrire un sondage (ou corriger un brouillon, ou un sondage refusé) et le
 * proposer à ceux qui publient. Seul le créateur y accède, avant la validation.
 */
#[Title('Écrire un sondage')]
class Editer extends Component
{
    public ?Sondage $sondage = null;

    public string $titre = '';

    public string $description = '';

    /** @var list<string> */
    public array $choix = ['', ''];

    public bool $choix_multiple = false;

    public bool $anonyme = false;

    public bool $resultats_en_direct = false;

    public bool $vote_modifiable = false;

    public bool $obligatoire = false;

    /** « tous » ou « cibles » (des promos, groupes ou rôles). */
    public string $public = 'tous';

    /** @var list<string> */
    public array $promos = [];

    /** @var list<string> */
    public array $groupes = [];

    /** @var list<string> */
    public array $roles = [];

    /** Date et heure de clôture saisies à l'heure de l'asso (datetime-local). */
    public string $cloture = '';

    public ?string $erreur = null;

    public function mount(?Sondage $sondage, Sondages $sondages): void
    {
        $pg = Auth::user();
        abort_unless($sondages->peutCreer($pg), 403);

        if ($sondage?->exists) {
            abort_unless($sondage->createur_pg_id === $pg->id && $sondage->statut->modifiable(), 403);
            $this->sondage = $sondage;
            $this->titre = $sondage->titre;
            $this->description = (string) $sondage->description;
            $this->choix = $sondage->choix()->pluck('libelle')->all();
            while (count($this->choix) < 2) {
                $this->choix[] = '';
            }
            $this->choix_multiple = $sondage->choix_multiple;
            $this->anonyme = $sondage->anonyme;
            $this->resultats_en_direct = $sondage->resultats_en_direct;
            $this->vote_modifiable = $sondage->vote_modifiable;
            $this->obligatoire = $sondage->obligatoire;
            $this->public = $sondage->tous_les_pg ? 'tous' : 'cibles';
            $cibles = $sondage->cibles()->get()->groupBy(fn ($c) => $c->type->value);
            $this->promos = $cibles->get('promo', collect())->pluck('valeur')->all();
            $this->groupes = $cibles->get('groupe', collect())->pluck('valeur')->all();
            $this->roles = $cibles->get('role', collect())->pluck('valeur')->all();
            $this->cloture = $sondage->clotureDansUnChamp();
        } else {
            // Par défaut : une semaine, à 23 h, heure de l'asso.
            $this->cloture = now()->timezone(Sondage::FUSEAU)->addDays(7)->setTime(23, 0)->format('Y-m-d\TH:i');
        }
    }

    public function ajouterChoix(): void
    {
        $this->choix[] = '';
    }

    public function retirerChoix(int $index): void
    {
        unset($this->choix[$index]);
        $this->choix = array_values($this->choix);
        while (count($this->choix) < 2) {
            $this->choix[] = '';
        }
    }

    /** Un vote anonyme ne se change pas : on décoche l'option. */
    public function updatedAnonyme(): void
    {
        if ($this->anonyme) {
            $this->vote_modifiable = false;
        }
    }

    /** @throws SondageRefuse */
    private function enregistrer(Sondages $sondages): Sondage
    {
        $cibles = [];
        if ($this->public === 'cibles') {
            foreach ($this->promos as $v) {
                $cibles[] = ['type' => 'promo', 'valeur' => $v];
            }
            foreach ($this->groupes as $v) {
                $cibles[] = ['type' => 'groupe', 'valeur' => $v];
            }
            foreach ($this->roles as $v) {
                $cibles[] = ['type' => 'role', 'valeur' => $v];
            }
        }

        $this->sondage = $sondages->enregistrer(Auth::user(), $this->sondage, [
            'titre' => $this->titre,
            'description' => $this->description,
            'choix' => $this->choix,
            'choix_multiple' => $this->choix_multiple,
            'anonyme' => $this->anonyme,
            'resultats_en_direct' => $this->resultats_en_direct,
            'vote_modifiable' => $this->vote_modifiable,
            'obligatoire' => $this->obligatoire,
            'tous_les_pg' => $this->public === 'tous',
            'cibles' => $cibles,
            'cloture_le' => Sondage::dateDepuisUnChamp($this->cloture),
        ]);

        return $this->sondage;
    }

    public function sauver(Sondages $sondages): void
    {
        $this->erreur = null;
        try {
            $this->enregistrer($sondages);
            session()->flash('message', 'Brouillon enregistré.');
            $this->dispatch('enregistre');
        } catch (SondageRefuse $e) {
            $this->erreur = $e->getMessage();
        }
    }

    public function proposer(Sondages $sondages): void
    {
        $this->erreur = null;
        try {
            $sondage = $this->enregistrer($sondages);
            $sondages->proposer($sondage, Auth::user());
        } catch (SondageRefuse $e) {
            $this->erreur = $e->getMessage();

            return;
        }

        session()->flash('message', 'Ton sondage est proposé : il part à ceux qui publient.');
        $this->redirectRoute('sondages.gestion', navigate: true);
    }

    public function render()
    {
        return view('ecrans.sondages.editer', [
            'refuse' => $this->sondage?->statut === StatutSondage::Refuse ? $this->sondage->motif_decision : null,
            'promosPossibles' => Pg::query()->whereNotNull('promo')->distinct()->orderByDesc('promo')->pluck('promo'),
            'groupesPossibles' => Groupe::query()->orderBy('nom')->get(['id', 'nom']),
            'rolesPossibles' => Role::query()->orderBy('nom')->get(['id', 'nom']),
        ]);
    }
}
