<?php

namespace App\Livewire\Contestations;

use App\Domaines\Argent\Entite;
use App\Domaines\Argent\EnvoisEntrePg;
use App\Domaines\Argent\HistoriqueDuPg;
use App\Domaines\Contestations\Contestation;
use App\Domaines\Contestations\ContestationRefusee;
use App\Domaines\Contestations\Contestations;
use App\Domaines\Pians\Pians;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Côté PG : tout ce qui a bougé sur ses comptes (buquages, recharges, envois),
 * de quoi contester un buquage récent, et le suivi de ses contestations avec
 * la réponse du trésorier (§ 3.12).
 */
#[Title('Mes buquages')]
class Mes extends Component
{
    /** @var array<string, string> motif, par « entité-mouvement » */
    public array $motifs = [];

    public ?string $erreur = null;

    /** Combien de mouvements la liste montre (« Voir plus » en ajoute autant). */
    public const PAR_PAGE = 15;

    public int $limite = self::PAR_PAGE;

    public function voirPlus(): void
    {
        $this->limite += self::PAR_PAGE;
    }

    public int $limiteAnciens = self::PAR_PAGE;

    public function voirPlusAnciens(): void
    {
        $this->limiteAnciens += self::PAR_PAGE;
    }

    public function contester(string $entite, int $mouvementId, Contestations $contestations): void
    {
        $this->erreur = null;
        try {
            $contestations->contester(Auth::user(), Entite::from((int) $entite), $mouvementId, $this->motifs["$entite-$mouvementId"] ?? '');
            unset($this->motifs["$entite-$mouvementId"]);
            session()->flash('message', 'Ta contestation est envoyée au trésorier. Il répond sous quelques jours.');
        } catch (ContestationRefusee $e) {
            $this->erreur = $e->getMessage();
        }
    }

    public function retirer(int $id, Contestations $contestations): void
    {
        $this->erreur = null;
        try {
            $contestations->retirer(Auth::user(), Contestation::findOrFail($id));
        } catch (ContestationRefusee $e) {
            $this->erreur = $e->getMessage();
        }
    }

    public function render(Contestations $contestations, HistoriqueDuPg $historique, EnvoisEntrePg $envois)
    {
        // Un de plus que ce qu'on montre : pour savoir s'il en reste (« Voir plus »).
        $trouves = $historique->mouvements(Auth::user(), $this->limite + 1);
        $mouvements = $trouves->take($this->limite);
        $annules = $historique->annules($mouvements);
        $anciens = $historique->anciens(Auth::id(), $this->limiteAnciens + 1);

        return view('ecrans.contestations.mes', [
            'mouvements' => $mouvements,
            'annules' => $annules,
            'anciens' => $anciens->take($this->limiteAnciens),
            'ilResteDesAnciens' => $anciens->count() > $this->limiteAnciens,
            'contestables' => $contestations->contestablesParmi($mouvements, $annules),
            'ilEnReste' => $trouves->count() > $this->limite,
            'details' => $contestations->details($mouvements),
            'libellesEnvois' => $envois->libelles($mouvements),
            // Les bars sont dans la base principale, même pour un buquage du compte MP.
            'nomsDesBars' => Pians::whereIn('id', $mouvements->pluck('pians_id')->merge($anciens->pluck('ligne.pians_id'))->filter()->unique())->pluck('nom', 'id'),
            'mesContestations' => $contestations->duDemandeur(Auth::user()),
        ]);
    }
}
