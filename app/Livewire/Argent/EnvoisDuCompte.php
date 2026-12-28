<?php

namespace App\Livewire\Argent;

use App\Domaines\Argent\Entite;
use App\Domaines\Argent\EnvoiEntrePg;
use App\Domaines\Argent\EnvoisEntrePg;
use App\Domaines\Argent\Exceptions\OperationRefusee;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\ModeService;
use App\Domaines\Droits\Permission;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Le trésorier suit les envois entre PG de son compte (§ 3.9) : les envois
 * « à vérifier » (même montant qu'une recharge toute récente) en tête, et
 * l'annulation par contre-écriture quand le destinataire est d'accord.
 * En mode service, avec un rôle qui a la permission « Trésorerie ».
 * Logique : App\Domaines\Argent\EnvoisEntrePg.
 */
#[Title('Envois entre PG')]
class EnvoisDuCompte extends Component
{
    /** Le compte suivi : la valeur de l'entité, en texte pour le sélecteur. */
    public string $entite = '';

    /** Motif d'annulation, par envoi (clé : id de l'envoi). */
    public array $motifs = [];

    public ?string $erreur = null;

    public function mount(): void
    {
        $this->entite = (string) $this->entites($this->appartenance())[0]->value;
    }

    /** Le rôle choisi en mode service, s'il a la trésorerie (revérifié à chaque action). */
    private function appartenance(): MembreRole
    {
        $appartenance = app(ModeService::class)->actif(Auth::user());
        abort_unless(
            in_array(Permission::Tresorerie->value, $appartenance?->niveau->permissions ?? [], true),
            403,
            'Passe en mode service avec un rôle de trésorerie.',
        );

        return $appartenance;
    }

    /**
     * Le compte du rôle (sa série ou son bar), ou les deux pour un rôle lié à rien (I-Resam).
     *
     * @return list<Entite>
     */
    private function entites(MembreRole $appartenance): array
    {
        $entite = $appartenance->role->entite ?? $appartenance->role->pians?->entite;

        return $entite ? [$entite] : Entite::cases();
    }

    private function entiteChoisie(MembreRole $appartenance): Entite
    {
        $entites = $this->entites($appartenance);
        $entite = ctype_digit($this->entite) ? Entite::tryFrom((int) $this->entite) : null;

        return in_array($entite, $entites, true) ? $entite : $entites[0];
    }

    public function annuler(int $envoiId, EnvoisEntrePg $envois): void
    {
        $entite = $this->entiteChoisie($this->appartenance());
        $this->erreur = null;
        $envoi = EnvoiEntrePg::de($entite)->findOrFail($envoiId);

        try {
            $envois->annuler(Auth::user(), $envoi, $this->motifs[$envoiId] ?? null);
        } catch (OperationRefusee $e) {
            $this->erreur = $e->getMessage();

            return;
        }

        unset($this->motifs[$envoiId]);
        session()->flash('message', 'Envoi annulé : le destinataire est débité et l’expéditeur recrédité du même montant.');
    }

    public function classer(int $envoiId, EnvoisEntrePg $envois): void
    {
        $entite = $this->entiteChoisie($this->appartenance());
        $envois->classerLeSignalement(Auth::user(), EnvoiEntrePg::de($entite)->findOrFail($envoiId));
        session()->flash('message', 'Signalement classé : l’envoi reste tel quel.');
    }

    public function render(EnvoisEntrePg $envois)
    {
        $appartenance = $this->appartenance();
        $entite = $this->entiteChoisie($appartenance);

        return view('ecrans.argent.envois-du-compte', [
            'entites' => $this->entites($appartenance),
            'entiteChoisie' => $entite,
            'derniers' => $envois->derniers($entite),
            'motifMax' => EnvoisEntrePg::MOTIF_ANNULATION_MAX,
        ]);
    }
}
