<?php

namespace App\Livewire\Rechargement;

use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\Montant;
use App\Domaines\Rechargement\HelloAsso;
use App\Domaines\Rechargement\RechargementEnLigne;
use App\Domaines\Rechargement\RechargementRefuse;
use App\Domaines\Rechargement\RechargementsEnLigne;
use App\Domaines\Reglages\Reglages;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Le PG recharge son compte Asso en ligne, par HelloAsso (étape 7) : il
 * choisit le montant, paie chez HelloAsso, revient ici ; le compte est
 * crédité dès que HelloAsso confirme le paiement.
 * Logique : App\Domaines\Rechargement\RechargementsEnLigne.
 */
#[Title('Recharger mon compte')]
class RechargerEnLigne extends Component
{
    public string $montant = '';

    public ?string $erreur = null;

    public function choisir(int $centimes): void
    {
        $this->montant = number_format($centimes / 100, 2, ',', '');
    }

    public function payer(RechargementsEnLigne $rechargements): void
    {
        $this->erreur = null;
        $centimes = Montant::lire($this->montant);
        if ($centimes === null) {
            $this->erreur = 'Montant illisible (exemple : 20,00).';

            return;
        }

        try {
            $rechargement = $rechargements->demarrer(Auth::user(), $centimes);
        } catch (RechargementRefuse $e) {
            $this->erreur = $e->getMessage();

            return;
        }

        // Le lien vient de HelloAsso et a été vérifié (HelloAsso::lienDeConfiance).
        $this->redirect($rechargement->lien_paiement);
    }

    /** Relit un paiement en attente (le PG a payé mais le crédit tarde). */
    public function reverifier(string $uuid, RechargementsEnLigne $rechargements): void
    {
        $rechargements->verifier($this->mien($uuid));
    }

    /** Retourne chez HelloAsso finir un paiement commencé il y a peu. */
    public function reprendre(string $uuid, RechargementsEnLigne $rechargements): void
    {
        $rechargement = $this->mien($uuid);
        if (! $rechargements->peutReprendre($rechargement)) {
            $this->erreur = 'Ce lien de paiement n’est plus valable : annule la ligne et recommence.';

            return;
        }

        $this->redirect($rechargement->lien_paiement);
    }

    public function annuler(string $uuid, RechargementsEnLigne $rechargements): void
    {
        $rechargements->annulerParLePg($this->mien($uuid), Auth::user());
    }

    private function mien(string $uuid): RechargementEnLigne
    {
        return RechargementEnLigne::query()->where('uuid', $uuid)->where('pg_id', Auth::id())->firstOrFail();
    }

    public function render(RechargementsEnLigne $rechargements, Journal $journal)
    {
        $pg = Auth::user();
        $min = (int) Reglages::valeur('rechargement.en_ligne_min_centimes');
        $max = (int) Reglages::valeur('rechargement.en_ligne_max_centimes');
        $retour = session('retour') ? RechargementEnLigne::query()->where('uuid', session('retour'))->where('pg_id', $pg->id)->first() : null;

        return view('ecrans.rechargement.recharger-en-ligne', [
            'ouvert' => $rechargements->ouvert(),
            'solde' => $journal->solde(Entite::Asso, $pg->id),
            'minimum' => $min,
            'maximum' => $max,
            // Des montants tout prêts, dans les bornes.
            'suggestions' => array_values(array_filter([1000, 2000, 5000], fn (int $c) => $c >= $min && $c <= $max)),
            'retour' => $retour,
            'derniers' => $rechargements->derniersDe($pg),
            'service' => $rechargements,
            'bacASable' => app(HelloAsso::class)->bacASable(),
        ]);
    }
}
