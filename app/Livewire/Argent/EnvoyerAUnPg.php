<?php

namespace App\Livewire\Argent;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Annuaire\RecherchePg;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\EnvoiEntrePg;
use App\Domaines\Argent\EnvoisEntrePg;
use App\Domaines\Argent\Exceptions\IdentifiantDejaUtilise;
use App\Domaines\Argent\Exceptions\OperationRefusee;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\Montant;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Envoyer de l'argent à un autre PG (§ 3.9), en deux temps : on prépare
 * (compte, destinataire, montant, motif), puis on relit et on confirme avec
 * son mot de passe. Tout est revérifié côté serveur au moment d'envoyer.
 * Logique : App\Domaines\Argent\EnvoisEntrePg.
 */
#[Title('Envoyer à un PG')]
class EnvoyerAUnPg extends Component
{
    /** Le compte choisi : la valeur de l'entité (1 = Asso, 2 = MP), en texte pour le sélecteur. */
    public string $entite = '';

    public string $recherche = '';

    public ?int $destinataireId = null;

    public string $montant = '';

    public string $motif = '';

    /** Deuxième temps : relire et confirmer. */
    public bool $aConfirmer = false;

    public string $motDePasse = '';

    /** Identifiant de l'opération : un double clic n'envoie qu'une fois. */
    public string $uuid = '';

    public ?string $erreur = null;

    /** L'envoi qu'on signale (« entité-id »), et ce qu'on en dit. */
    public ?string $signaler = null;

    public string $motifSignalement = '';

    public function mount(EnvoisEntrePg $envois): void
    {
        $comptes = $envois->comptesDe(Auth::user());
        $this->entite = (string) ($comptes[0] ?? Entite::Asso)->value;
        $this->uuid = (string) Str::uuid();
    }

    public function ouvrirLeSignalement(string $cle): void
    {
        $this->signaler = $cle;
        $this->reset('motifSignalement', 'erreur');
    }

    public function envoyerLeSignalement(EnvoisEntrePg $envois): void
    {
        [$entite, $id] = array_pad(explode('-', (string) $this->signaler, 2), 2, '');
        $envoi = EnvoiEntrePg::de(Entite::tryFrom((int) $entite) ?? abort(404))->findOrFail((int) $id);
        $this->erreur = null;

        try {
            $envois->signaler(Auth::user(), $envoi, $this->motifSignalement);
        } catch (OperationRefusee $e) {
            $this->erreur = $e->getMessage();

            return;
        }

        $this->reset('signaler', 'motifSignalement');
        session()->flash('message', 'Signalement envoyé au trésorier.');
    }

    private function entiteChoisie(): ?Entite
    {
        $entite = ctype_digit($this->entite) ? Entite::tryFrom((int) $this->entite) : null;

        return $entite && in_array($entite, app(EnvoisEntrePg::class)->comptesDe(Auth::user()), true) ? $entite : null;
    }

    public function updatedEntite(): void
    {
        // Le destinataire choisi n'a peut-être pas de compte sur l'autre entité.
        $this->destinataireId = null;
        $this->aConfirmer = false;
    }

    public function choisir(int $id): void
    {
        $this->destinataireId = $id;
        $this->recherche = '';
        $this->erreur = null;
    }

    public function changerDestinataire(): void
    {
        $this->destinataireId = null;
        $this->aConfirmer = false;
    }

    /** Premier temps : tout est vérifié, on montre le récapitulatif. */
    public function preparer(EnvoisEntrePg $envois): void
    {
        $this->erreur = null;
        $entite = $this->entiteChoisie();
        if (! $entite) {
            $this->erreur = 'Choisis le compte à débiter.';

            return;
        }

        try {
            $envois->verifier(Auth::user(), $this->destinataire(), $entite, $this->centimes());
        } catch (OperationRefusee $e) {
            $this->erreur = $e->getMessage();

            return;
        }

        if (mb_strlen(trim($this->motif)) > EnvoisEntrePg::MOTIF_MAX) {
            $this->erreur = 'Le motif est trop long ('.EnvoisEntrePg::MOTIF_MAX.' caractères au plus).';

            return;
        }

        $this->aConfirmer = true;
    }

    public function modifier(): void
    {
        $this->aConfirmer = false;
        $this->motDePasse = '';
        $this->erreur = null;
    }

    /** Deuxième temps : le mot de passe, et l'argent part. */
    public function envoyer(EnvoisEntrePg $envois): void
    {
        $this->erreur = null;
        $motDePasse = $this->motDePasse;
        // Le mot de passe ne reste pas dans l'état du composant.
        $this->motDePasse = '';

        $entite = $this->entiteChoisie();
        $destinataire = $this->destinataire();
        $centimes = $this->centimes();
        if (! $this->aConfirmer || ! $entite || ! $destinataire || $centimes === null) {
            $this->aConfirmer = false;
            $this->erreur = 'Reprends l’envoi depuis le début.';

            return;
        }

        try {
            $envoi = $envois->envoyer(Auth::user(), $destinataire, $entite, $centimes, $motDePasse, $this->motif, $this->uuid);
        } catch (IdentifiantDejaUtilise) {
            // Mauvais réseau : l'opération d'avant est passée sans que la page le sache, et a gardé
            // son identifiant. On en prend un nouveau, sinon tout ce qui suit serait refusé.
            $this->uuid = (string) Str::uuid();
            $this->erreur = 'Ton envoi d’avant était bien parti : il est sur ton accueil. Si celui-ci en est un autre, confirme à nouveau.';

            return;
        } catch (OperationRefusee $e) {
            $this->erreur = $e->getMessage();

            return;
        }

        session()->flash('message', Montant::formater($envoi->montant_centimes).' envoyés à '.$destinataire->nomAffiche().' depuis ton compte '.$entite->libelle().'.');
        $this->reset('recherche', 'destinataireId', 'montant', 'motif', 'aConfirmer');
        $this->uuid = (string) Str::uuid();
        $this->dispatch('enregistre', cle: 'envoi');
    }

    /** Le montant saisi, en centimes (null si illisible ; un texte démesuré est refusé avant tout calcul). */
    private function centimes(): ?int
    {
        return mb_strlen($this->montant) <= 12 ? Montant::lire($this->montant) : null;
    }

    private function destinataire(): ?Pg
    {
        return $this->destinataireId ? Pg::find($this->destinataireId) : null;
    }

    public function render(EnvoisEntrePg $envois, Journal $journal)
    {
        $pg = Auth::user();
        $comptes = $envois->comptesDe($pg);
        $entite = $this->entiteChoisie();
        $destinataire = $this->destinataire();

        $resultats = collect();
        if ($entite && ! $destinataire && RecherchePg::assezLongue($this->recherche)) {
            $resultats = $envois->rechercherDestinataires($pg, $entite, $this->recherche);
        }
        $solde = $entite ? (int) $journal->solde($entite, $pg->id) : null;

        return view('ecrans.argent.envoyer-a-un-pg', [
            'comptes' => $comptes,
            'entiteChoisie' => $entite,
            'solde' => $solde,
            'destinataire' => $destinataire,
            'resultats' => $resultats,
            'centimes' => $this->centimes(),
            'derniers' => $envois->derniersDe($pg),
            'motifMax' => EnvoisEntrePg::MOTIF_MAX,
        ]);
    }
}
