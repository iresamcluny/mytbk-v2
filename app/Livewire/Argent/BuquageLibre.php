<?php

namespace App\Livewire\Argent;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Annuaire\RecherchePg;
use App\Domaines\Argent\BuquagesLibres;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Exceptions\IdentifiantDejaUtilise;
use App\Domaines\Argent\Exceptions\OperationRefusee;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\Montant;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\ModeService;
use App\Domaines\Droits\Permission;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Buquage libre d'un trésorier (§ 4.1) : choisir le PG, débiter ou créditer
 * un montant libre avec une description et un motif, annuler avec un motif.
 * En mode service, avec un rôle qui a « Buquage libre ».
 * Logique : App\Domaines\Argent\BuquagesLibres.
 */
#[Title('Buquage libre')]
class BuquageLibre extends Component
{
    public string $recherche = '';

    #[Url(as: 'pg')]
    public ?int $cibleId = null;

    /** Le compte choisi : la valeur de l'entité (1 = Asso, 2 = MP), en texte pour le sélecteur. */
    #[Url(as: 'compte')]
    public string $entite = '';

    public string $sens = BuquagesLibres::DEBIT;

    public string $montant = '';

    public string $description = '';

    public string $motif = '';

    /** Identifiant de l'opération : un double clic ne débite qu'une fois. */
    public string $uuid = '';

    /** Le buquage dont on saisit le motif d'annulation. */
    public ?int $aAnnuler = null;

    public string $motifAnnulation = '';

    public ?string $erreur = null;

    public function mount(Journal $journal): void
    {
        $appartenance = $this->appartenance();
        $entite = $this->entiteChoisie($appartenance) ?? $this->entites($appartenance)[0];
        $this->entite = (string) $entite->value;
        // Arrivé par « Solder » : un compte qui doit de l'argent se crédite.
        if ($this->cibleId && ($journal->solde($entite, $this->cibleId) ?? 0) < 0) {
            $this->sens = BuquagesLibres::CREDIT;
        }
        $this->uuid = (string) Str::uuid();
    }

    /** Le rôle choisi en mode service, s'il permet le buquage libre (revérifié à chaque action). */
    private function appartenance(): MembreRole
    {
        $appartenance = app(ModeService::class)->actif(Auth::user());

        abort_unless(
            $appartenance && in_array(Permission::BuquageLibre->value, $appartenance->niveau->permissions, true),
            403,
            'Passe en mode service avec un rôle qui permet le buquage libre.',
        );

        return $appartenance;
    }

    /**
     * Le compte de l'entité du rôle (sa série ou son bar), ou les deux pour
     * un rôle qui n'est lié à rien (I-Resam).
     *
     * @return list<Entite>
     */
    private function entites(MembreRole $appartenance): array
    {
        $entite = $appartenance->role->entite ?? $appartenance->role->pians?->entite;

        return $entite ? [$entite] : Entite::cases();
    }

    private function entiteChoisie(MembreRole $appartenance): ?Entite
    {
        $entite = ctype_digit($this->entite) ? Entite::tryFrom((int) $this->entite) : null;

        return $entite && in_array($entite, $this->entites($appartenance), true) ? $entite : null;
    }

    public function choisirCible(int $id): void
    {
        $this->cibleId = $id;
        $this->recherche = '';
    }

    public function changerCible(): void
    {
        $this->cibleId = null;
    }

    public function buquer(BuquagesLibres $buquages): void
    {
        $appartenance = $this->appartenance();
        $this->erreur = null;
        $entite = $this->entiteChoisie($appartenance);
        $cible = $this->cibleId ? Pg::find($this->cibleId) : null;
        $centimes = Montant::lire($this->montant);

        if (! $entite) {
            $this->erreur = 'Choisis le compte.';

            return;
        }
        if (! $cible) {
            $this->erreur = 'Choisis d’abord la personne.';

            return;
        }
        if ($centimes === null) {
            $this->erreur = 'Montant illisible (exemple : 12,50).';

            return;
        }

        try {
            $buquages->buquer(Auth::user(), $cible, $entite, $this->sens, $centimes, $this->description, $this->motif, $this->uuid);
        } catch (IdentifiantDejaUtilise) {
            // Mauvais réseau : l'opération d'avant est passée sans que la page le sache, et a gardé
            // son identifiant. On en prend un nouveau, sinon tout ce qui suit serait refusé.
            $this->uuid = (string) Str::uuid();
            $this->erreur = 'Le buquage d’avant était bien passé : il est dans la liste en dessous. Si celui-ci en est un autre, valide à nouveau.';

            return;
        } catch (OperationRefusee $e) {
            $this->erreur = $e->getMessage();

            return;
        }

        $verbe = $this->sens === BuquagesLibres::CREDIT ? 'crédités' : 'débités';
        session()->flash('message', $cible->nomAffiche().' : '.Montant::formater($centimes)." $verbe sur le compte ".$entite->libelle().'. Tu peux l’annuler dans la liste en dessous.');
        $this->reset('cibleId', 'montant', 'description', 'motif');
        $this->sens = BuquagesLibres::DEBIT;
        $this->uuid = (string) Str::uuid();
    }

    public function demanderAnnulation(int $mouvementId): void
    {
        $this->appartenance();
        $this->aAnnuler = $mouvementId;
        $this->motifAnnulation = '';
        $this->erreur = null;
    }

    public function renoncerAnnulation(): void
    {
        $this->aAnnuler = null;
        $this->motifAnnulation = '';
    }

    public function annuler(BuquagesLibres $buquages): void
    {
        $appartenance = $this->appartenance();
        $this->erreur = null;
        $entite = $this->entiteChoisie($appartenance);
        abort_unless($entite && $this->aAnnuler, 403);

        try {
            $mouvement = Mouvement::de($entite)->where('type', TypeMouvement::BuquageLibre->value)->findOrFail($this->aAnnuler);
            $buquages->annuler(Auth::user(), $mouvement, $this->motifAnnulation);
        } catch (OperationRefusee $e) {
            $this->erreur = $e->getMessage();

            return;
        }

        $this->renoncerAnnulation();
        session()->flash('message', 'Buquage libre annulé : le compte du PG est remis comme avant.');
    }

    public function render(BuquagesLibres $buquages, Journal $journal)
    {
        $appartenance = $this->appartenance();
        $entites = $this->entites($appartenance);
        $entite = $this->entiteChoisie($appartenance) ?? $entites[0];
        $cible = $this->cibleId ? Pg::find($this->cibleId) : null;

        $resultats = collect();
        if (! $cible && RecherchePg::assezLongue($this->recherche)) {
            $resultats = Pg::query()->whereNull('anonymise_le')
                ->whereKeyNot(Auth::id())
                ->recherche($this->recherche)->orderBy('buque')->limit(5)->get();
        }

        return view('ecrans.argent.buquage-libre', [
            'entites' => $entites,
            'entiteChoisie' => $entite,
            'cible' => $cible,
            'soldeCible' => $cible ? $journal->solde($entite, $cible->id) : null,
            'resultats' => $resultats,
            'derniers' => $buquages->derniers($entite),
            'maximum' => BuquagesLibres::maximum(),
        ]);
    }
}
