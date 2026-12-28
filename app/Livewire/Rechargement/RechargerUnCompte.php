<?php

namespace App\Livewire\Rechargement;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Annuaire\RecherchePg;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Exceptions\IdentifiantDejaUtilise;
use App\Domaines\Argent\Exceptions\OperationRefusee;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\Montant;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Argent\MoyenDeRechargement;
use App\Domaines\Argent\Rechargements;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\ModeService;
use App\Domaines\Droits\Permission;
use App\Domaines\Reglages\Reglages;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Recharger un compte « à l'ancienne » (§ 3.2) : la personne qui a encaissé
 * du liquide, un chèque, un virement ou une CB au TPE des harpag's crédite le
 * PG, et peut annuler (contre-écriture). En mode service, avec un rôle qui a
 * « Recharger à l'ancienne » (ou « Appro liquide MP » pour le liquide du
 * compte 2). Logique : App\Domaines\Argent\Rechargements.
 */
#[Title('Recharger un compte')]
class RechargerUnCompte extends Component
{
    public string $recherche = '';

    public ?int $cibleId = null;

    /** Le compte choisi : la valeur de l'entité (1 = Asso, 2 = MP), en texte pour le sélecteur. */
    public string $entite = '';

    public string $moyen = '';

    public string $montant = '';

    public string $reference = '';

    /** Identifiant de l'opération : un double clic ne crédite qu'une fois. */
    public string $uuid = '';

    public ?string $erreur = null;

    public function mount(): void
    {
        $appartenance = $this->appartenance();
        $this->entite = (string) $this->entites($appartenance)[0]->value;
        $this->moyen = ($this->moyens($appartenance, Entite::from($this->entite))[0] ?? MoyenDeRechargement::Liquide)->value;
        $this->uuid = (string) Str::uuid();
    }

    /** Le rôle choisi en mode service, s'il permet de recharger (revérifié à chaque action). */
    private function appartenance(): MembreRole
    {
        $appartenance = app(ModeService::class)->actif(Auth::user());
        $permissions = $appartenance?->niveau->permissions ?? [];

        abort_unless(
            in_array(Permission::RechargerALAncienne->value, $permissions, true) || in_array(Permission::ApproLiquideMp->value, $permissions, true),
            403,
            'Passe en mode service avec un rôle qui permet de recharger les comptes.',
        );
        abort_if($this->entites($appartenance) === [], 403, 'Ce rôle ne recharge aucun compte.');

        return $appartenance;
    }

    /**
     * Les comptes que le rôle touche : celui de sa série (ou de son bar), ou
     * les deux pour un rôle qui n'est lié à rien (I-Resam).
     *
     * @return list<Entite>
     */
    private function entites(MembreRole $appartenance): array
    {
        $entite = $appartenance->role->entite ?? $appartenance->role->pians?->entite;
        $entites = $entite ? [$entite] : Entite::cases();

        return array_values(array_filter($entites, fn (Entite $e) => $this->moyens($appartenance, $e) !== []));
    }

    /** @return list<MoyenDeRechargement> */
    private function moyens(MembreRole $appartenance, Entite $entite): array
    {
        $permissions = $appartenance->niveau->permissions;
        $tout = in_array(Permission::RechargerALAncienne->value, $permissions, true);
        $liquideMp = in_array(Permission::ApproLiquideMp->value, $permissions, true);

        return array_values(array_filter(
            MoyenDeRechargement::cases(),
            fn (MoyenDeRechargement $m) => in_array($entite, $m->entites(), true)
                && ($tout || ($liquideMp && $entite === Entite::Mp && $m === MoyenDeRechargement::Liquide)),
        ));
    }

    private function entiteChoisie(): ?Entite
    {
        return ctype_digit($this->entite) ? Entite::tryFrom((int) $this->entite) : null;
    }

    /** @return array{0: Entite, 1: MoyenDeRechargement}|null le compte et le moyen choisis, s'ils sont permis */
    private function choix(MembreRole $appartenance): ?array
    {
        $entite = $this->entiteChoisie();
        $moyen = MoyenDeRechargement::tryFrom($this->moyen);
        if (! $entite || ! $moyen || ! in_array($entite, $this->entites($appartenance), true) || ! in_array($moyen, $this->moyens($appartenance, $entite), true)) {
            return null;
        }

        return [$entite, $moyen];
    }

    public function updatedEntite(): void
    {
        $appartenance = $this->appartenance();
        $entite = $this->entiteChoisie();
        $moyens = $entite ? $this->moyens($appartenance, $entite) : [];
        if (! in_array(MoyenDeRechargement::tryFrom($this->moyen), $moyens, true)) {
            $this->moyen = ($moyens[0] ?? MoyenDeRechargement::Liquide)->value;
        }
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

    public function recharger(Rechargements $rechargements): void
    {
        $appartenance = $this->appartenance();
        $this->erreur = null;
        $choix = $this->choix($appartenance);
        $cible = $this->cibleId ? Pg::find($this->cibleId) : null;
        $centimes = Montant::lire($this->montant);

        if (! $choix) {
            $this->erreur = 'Choisis le compte et le moyen de paiement.';

            return;
        }
        if (! $cible) {
            $this->erreur = 'Choisis d’abord la personne.';

            return;
        }
        if ($centimes === null) {
            $this->erreur = 'Montant illisible (exemple : 20,00).';

            return;
        }

        [$entite, $moyen] = $choix;

        try {
            $rechargements->crediter(Auth::user(), $cible, $entite, $moyen, $centimes, $this->reference, $this->uuid);
        } catch (IdentifiantDejaUtilise) {
            // Mauvais réseau : l'opération d'avant est passée sans que la page le sache, et a gardé
            // son identifiant. On en prend un nouveau, sinon tout ce qui suit serait refusé.
            $this->uuid = (string) Str::uuid();
            $this->erreur = 'Le rechargement d’avant était bien passé : il est dans la liste en dessous. Si celui-ci en est un autre, valide à nouveau.';

            return;
        } catch (OperationRefusee $e) {
            $this->erreur = $e->getMessage();

            return;
        }

        session()->flash('message', $cible->nomAffiche().' : '.Montant::formater($centimes).' crédités sur le compte '.$entite->libelle().' ('.$moyen->libelle().'). Tu peux l’annuler dans la liste en dessous.');
        $this->reset('cibleId', 'montant', 'reference');
        $this->uuid = (string) Str::uuid();
    }

    public function annuler(int $mouvementId, Rechargements $rechargements): void
    {
        $appartenance = $this->appartenance();
        $this->erreur = null;
        $entite = $this->entiteChoisie();
        abort_unless($entite && in_array($entite, $this->entites($appartenance), true), 403);

        try {
            $mouvement = Mouvement::de($entite)->findOrFail($mouvementId);
            $moyen = MoyenDeRechargement::depuisMouvement($mouvement);
            abort_unless($moyen && in_array($moyen, $this->moyens($appartenance, $entite), true), 403);
            $rechargements->annuler(Auth::user(), $mouvement);
        } catch (OperationRefusee $e) {
            $this->erreur = $e->getMessage();

            return;
        }

        session()->flash('message', 'Rechargement annulé : le compte du PG est débité d’autant.');
    }

    public function render(Rechargements $rechargements, Journal $journal)
    {
        $appartenance = $this->appartenance();
        $entites = $this->entites($appartenance);
        $entite = $this->entiteChoisie() ?? $entites[0];
        $moyens = $this->moyens($appartenance, $entite);
        $moyen = MoyenDeRechargement::tryFrom($this->moyen);
        $cible = $this->cibleId ? Pg::find($this->cibleId) : null;

        $resultats = collect();
        if (! $cible && RecherchePg::assezLongue($this->recherche)) {
            $resultats = Pg::query()->whereNull('anonymise_le')->where('etat', '!=', EtatCompte::Archive->value)
                ->recherche($this->recherche)->orderBy('buque')->limit(5)->get();
        }

        return view('ecrans.rechargement.recharger-un-compte', [
            'entites' => $entites,
            'entiteChoisie' => $entite,
            'moyens' => $moyens,
            'moyenChoisi' => in_array($moyen, $moyens, true) ? $moyen : null,
            'cible' => $cible,
            'soldeCible' => $cible ? $journal->solde($entite, $cible->id) : null,
            'resultats' => $resultats,
            'derniers' => $rechargements->derniers($entite, $moyens),
            'minimum' => (int) Reglages::valeur('rechargement.montant_min_centimes'),
            'maximum' => (int) Reglages::valeur('rechargement.montant_max_centimes'),
        ]);
    }
}
