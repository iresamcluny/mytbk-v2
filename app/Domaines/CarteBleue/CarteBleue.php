<?php

namespace App\Domaines\CarteBleue;

use App\Domaines\Amphis\Horloge;
use App\Domaines\Annuaire\LecteurTableur;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Montant;
use App\Domaines\Droits\Permission;
use App\Domaines\Harpags\EcritureCsv;
use App\Domaines\Historique\Historique;
use App\Domaines\Justificatifs\Justificatif;
use App\Domaines\Justificatifs\JustificatifRefuse;
use App\Domaines\Justificatifs\Justificatifs;
use App\Domaines\Justificatifs\StatutJustificatif;
use App\Domaines\Reglages\Reglages;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use ZipArchive;

/**
 * La carte bleue de l'asso (compte Asso seulement, § 4.2) :
 *
 * - **Prêt** : qui a la carte, rendue ou non (une seule personne à la fois).
 * - **Dépenses** : déclarées par un harpag's avec leur pièce (obligatoire :
 *   photo ou PDF avec le TTC, ou « ticket perdu » avec un motif).
 * - **Relevé bancaire** : importé en CSV (modèle téléchargeable), chaque débit
 *   est rapproché d'une dépense déclarée (même montant, date proche, réglage
 *   `carte_bleue.tolerance_jours`) ; ce qui ne se rapproche pas est signalé.
 * - **Budgets** : des enveloppes auxquelles on rattache les dépenses.
 * - **Exports** : CSV et archive ZIP des pièces pour la compta.
 *
 * Droits : DeclarerDepenseCb (déclarer, voir celles de l'entité) et
 * GererCarteBleue (prêt, relevé, budgets, vérification des pièces, exports),
 * par un rôle lié à l'entité Asso. Rien ne se supprime : on retire, on défait.
 */
class CarteBleue
{
    /** Dépenses proposées au plus pour une ligne du relevé (les plus proches en date). */
    private const DEPENSES_PROPOSEES = 30;

    public function __construct(private Justificatifs $justificatifs) {}

    // --- Droits ---------------------------------------------------------------------------------

    public function peutGerer(Pg $pg): bool
    {
        return $this->justificatifs->roleDeVerification($pg, Entite::Asso, Permission::GererCarteBleue) !== null;
    }

    /** Celui qui a la carte en ce moment (n'importe quel PG à qui on l'a prêtée). */
    public function detient(Pg $pg): bool
    {
        return PretCarte::where('pg_id', $pg->id)->whereNull('rendue_le')->exists();
    }

    /** Il a rendu la carte, mais sa saisie n'est pas encore validée : il peut encore déclarer et joindre ses pièces. */
    public function retourEnAttente(Pg $pg): bool
    {
        return PretCarte::where('pg_id', $pg->id)->whereNotNull('rendue_le')->whereNull('retour_valide_le')->exists();
    }

    /** @return Collection<int, CarteBancaire> les cartes que ce PG a en ce moment, ou dont il doit encore faire valider la saisie */
    public function cartesDe(Pg $pg): Collection
    {
        $prets = PretCarte::where('pg_id', $pg->id)->where(fn ($q) => $q->whereNull('rendue_le')->orWhereNull('retour_valide_le'));

        return CarteBancaire::whereIn('id', $prets->pluck('carte_id'))->orderBy('nom')->get();
    }

    // --- Les cartes ----------------------------------------------------------------------------------

    /** @return Collection<int, CarteBancaire> */
    public function cartes(bool $seulementActives = true): Collection
    {
        return CarteBancaire::query()->when($seulementActives, fn ($q) => $q->where('actif', true))->orderByDesc('actif')->orderBy('nom')->get();
    }

    public function ajouterUneCarte(Pg $par, string $nom, ?string $derniersChiffres = null): CarteBancaire
    {
        $this->exigerGestion($par);
        $nom = trim($nom);
        $chiffres = trim((string) $derniersChiffres);
        if (mb_strlen($nom) < 2 || mb_strlen($nom) > 60) {
            throw new CarteBleueRefusee('Donne un nom à la carte (60 caractères au plus).');
        }
        if ($chiffres !== '' && ! preg_match('/^\d{4}$/', $chiffres)) {
            throw new CarteBleueRefusee('Indique seulement les 4 derniers chiffres de la carte (jamais le numéro entier).');
        }
        if (CarteBancaire::whereRaw('LOWER(nom) = ?', [mb_strtolower($nom)])->exists()) {
            throw new CarteBleueRefusee('Une carte porte déjà ce nom.');
        }

        $carte = CarteBancaire::create(['nom' => $nom, 'derniers_chiffres' => $chiffres ?: null]);
        Historique::noter('carte_bleue.carte_ajoutee', $carte, [], $par->id);

        return $carte;
    }

    /** Désactive ou réactive une carte (elle ne se supprime pas : ses dépenses y restent rattachées). */
    public function basculerLaCarte(Pg $par, CarteBancaire $carte): void
    {
        $this->exigerGestion($par);
        $carte->refresh();
        if ($carte->actif && PretCarte::where('carte_id', $carte->id)->whereNull('rendue_le')->exists()) {
            throw new CarteBleueRefusee('Cette carte est prêtée : marque-la rendue avant de la désactiver.');
        }
        $carte->update(['actif' => ! $carte->actif]);
        Historique::noter($carte->actif ? 'carte_bleue.carte_reactivee' : 'carte_bleue.carte_desactivee', $carte, [], $par->id);
    }

    /**
     * La carte voulue : celle qu'on a choisie, sinon la seule carte active.
     * Avec plusieurs cartes, il faut choisir.
     *
     * @param  ?Collection<int, CarteBancaire>  $preferees  des cartes à préférer si aucune n'est choisie (celles qu'on a en main)
     *
     * @throws CarteBleueRefusee
     */
    private function carteChoisie(?int $carteId, ?Collection $preferees = null): CarteBancaire
    {
        if ($carteId !== null) {
            return CarteBancaire::where('actif', true)->find($carteId) ?? throw new CarteBleueRefusee('Cette carte n’existe pas ou est désactivée.');
        }
        if ($preferees?->count() === 1) {
            return $preferees->first();
        }
        $actives = $this->cartes();
        if ($actives->count() === 1) {
            return $actives->first();
        }

        throw new CarteBleueRefusee($actives->isEmpty() ? 'Aucune carte n’est active : ajoutes-en une.' : 'Choisis la carte.');
    }

    /** Un rôle de l'asso avec la permission, ou le PG qui a la carte entre les mains. */
    public function peutDeclarer(Pg $pg): bool
    {
        return $this->detient($pg)
            || $this->retourEnAttente($pg)
            || $this->voitToutesLesDepenses($pg);
    }

    private function exigerGestion(Pg $pg): void
    {
        if (! $this->peutGerer($pg)) {
            throw new CarteBleueRefusee('Tu n’as pas le droit de gérer la carte bleue de l’asso.');
        }
    }

    private function exigerDeclarant(Pg $pg): void
    {
        if (! $this->peutDeclarer($pg)) {
            throw new CarteBleueRefusee('Tu n’as pas le droit de déclarer une dépense à la carte bleue de l’asso.');
        }
    }

    // --- Prêt de la carte ------------------------------------------------------------------------

    public function detenteur(?CarteBancaire $carte = null): ?PretCarte
    {
        return PretCarte::with('detenteur', 'carte')->whereNull('rendue_le')
            ->when($carte, fn ($q) => $q->where('carte_id', $carte->id))->latest('id')->first();
    }

    /** @return Collection<int, PretCarte> les prêts en cours, une ligne par carte prêtée */
    public function pretsEnCours(): Collection
    {
        return PretCarte::with('detenteur', 'carte')->whereNull('rendue_le')->orderBy('carte_id')->get();
    }

    /** @return Collection<int, PretCarte> */
    public function historiqueDesPrets(int $limite = 10): Collection
    {
        return PretCarte::with('detenteur', 'carte')->latest('id')->limit($limite)->get();
    }

    public function preter(Pg $par, Pg $a, ?string $note = null, ?int $carteId = null): PretCarte
    {
        $this->exigerGestion($par);
        $carte = $this->carteChoisie($carteId);

        return DB::transaction(function () use ($par, $a, $note, $carte) {
            $ouvert = PretCarte::where('carte_id', $carte->id)->whereNull('rendue_le')->lockForUpdate()->first();
            if ($ouvert) {
                throw new CarteBleueRefusee('Cette carte est déjà prêtée : marque-la rendue avant de la prêter à quelqu’un d’autre.');
            }
            $pret = PretCarte::create(['carte_id' => $carte->id, 'pg_id' => $a->id, 'prete_par_pg_id' => $par->id, 'note' => $note ? mb_substr(trim($note), 0, 120) : null, 'prete_le' => now()]);
            Historique::noter('carte_bleue.pretee', $pret, ['a' => $a->id], $par->id);

            return $pret;
        });
    }

    /** Le trésorier, ou celui qui a la carte, la marque rendue : le retour reste à valider par le trésorier. */
    public function rendre(Pg $par, PretCarte $pret): void
    {
        if ($pret->pg_id !== $par->id) {
            $this->exigerGestion($par);
        }

        DB::transaction(function () use ($par, $pret) {
            $pret = PretCarte::whereKey($pret->id)->lockForUpdate()->firstOrFail();
            if ($pret->rendue_le !== null) {
                throw new CarteBleueRefusee('Cette carte est déjà marquée rendue.');
            }
            $pret->update(['rendue_le' => now()]);
            Historique::noter('carte_bleue.rendue', $pret, [], $par->id);
        });
    }

    /** Retour en arrière : la carte n'était pas rendue (le titulaire le peut tant que le trésorier n'a pas validé). */
    public function annulerLeRetour(Pg $par, PretCarte $pret): void
    {
        if ($pret->pg_id !== $par->id || $pret->retour_valide_le !== null) {
            $this->exigerGestion($par);
        }

        DB::transaction(function () use ($par, $pret) {
            if (PretCarte::where('carte_id', $pret->carte_id)->whereNull('rendue_le')->lockForUpdate()->exists()) {
                throw new CarteBleueRefusee('La carte est déjà repartie avec quelqu’un d’autre.');
            }
            $pret = PretCarte::whereKey($pret->id)->lockForUpdate()->firstOrFail();
            $pret->update(['rendue_le' => null, 'retour_valide_le' => null, 'retour_valide_par_pg_id' => null]);
            Historique::noter('carte_bleue.retour_annule', $pret, [], $par->id);
        });
    }

    /** @return Collection<int, PretCarte> les cartes rendues dont la saisie attend le trésorier */
    public function retoursAValider(): Collection
    {
        return PretCarte::with('detenteur', 'carte')->whereNotNull('rendue_le')->whereNull('retour_valide_le')->orderBy('rendue_le')->get();
    }

    /** @return Collection<int, DepenseCb> ce que le titulaire a déclaré pendant son prêt (retirées exclues) */
    public function depensesDuPret(PretCarte $pret): Collection
    {
        return DepenseCb::where('carte_id', $pret->carte_id)->where('declarant_pg_id', $pret->pg_id)
            ->whereNull('annulee_le')->where('created_at', '>=', $pret->prete_le)
            ->when($pret->rendue_le && $pret->retour_valide_le, fn ($q) => $q->where('created_at', '<=', $pret->retour_valide_le))
            ->orderBy('depense_le')->get();
    }

    /** Le trésorier a vérifié la saisie : le prêt est clos. */
    public function validerLeRetour(Pg $par, PretCarte $pret): void
    {
        $this->exigerGestion($par);

        DB::transaction(function () use ($par, $pret) {
            $pret = PretCarte::whereKey($pret->id)->lockForUpdate()->firstOrFail();
            if ($pret->rendue_le === null) {
                throw new CarteBleueRefusee('La carte n’est pas encore rendue.');
            }
            if ($pret->retour_valide_le !== null) {
                throw new CarteBleueRefusee('Ce retour est déjà validé.');
            }
            $pret->update(['retour_valide_le' => now(), 'retour_valide_par_pg_id' => $par->id]);
            Historique::noter('carte_bleue.retour_valide', $pret, [], $par->id);
        });
    }

    /** Retour en arrière : le prêt redevient « à valider ». */
    public function annulerLaValidation(Pg $par, PretCarte $pret): void
    {
        $this->exigerGestion($par);

        DB::transaction(function () use ($par, $pret) {
            $pret = PretCarte::whereKey($pret->id)->lockForUpdate()->firstOrFail();
            if ($pret->retour_valide_le === null) {
                throw new CarteBleueRefusee('Ce retour n’est pas validé.');
            }
            $pret->update(['retour_valide_le' => null, 'retour_valide_par_pg_id' => null]);
            Historique::noter('carte_bleue.validation_annulee', $pret, [], $par->id);
        });
    }

    // --- Dépenses -----------------------------------------------------------------------------------

    /**
     * Déclare une dépense avec sa pièce, ou rien du tout.
     *
     * @throws CarteBleueRefusee
     * @throws JustificatifRefuse
     */
    public function declarer(Pg $declarant, int $montantCentimes, string $date, string $commercant, string $motif, ?int $budgetId, ?UploadedFile $fichier, bool $ticketPerdu, ?string $motifPerdu, ?int $carteId = null): DepenseCb
    {
        $this->exigerDeclarant($declarant);
        $carte = $this->carteChoisie($carteId, $this->cartesDe($declarant));

        if ($montantCentimes <= 0) {
            throw new CarteBleueRefusee('Saisis le montant payé (exemple : 54,20).');
        }
        try {
            $jour = Carbon::createFromFormat('Y-m-d', $date)->startOfDay();
        } catch (\Throwable) {
            throw new CarteBleueRefusee('Choisis la date de la dépense.');
        }
        // Le jour de l'école : à 0 h 30, la base (UTC) est encore la veille.
        if ($jour->toDateString() > Horloge::aujourdhui()) {
            throw new CarteBleueRefusee('La date de la dépense est dans le futur.');
        }
        $commercant = trim($commercant);
        $motif = trim($motif);
        if (mb_strlen($commercant) < 2 || mb_strlen($commercant) > 120) {
            throw new CarteBleueRefusee('Indique chez qui tu as payé (120 caractères au plus).');
        }
        if (mb_strlen($motif) < 3 || mb_strlen($motif) > 200) {
            throw new CarteBleueRefusee('Explique à quoi sert la dépense (3 à 200 caractères).');
        }
        if ($budgetId !== null && ! BudgetCb::where('actif', true)->whereKey($budgetId)->exists()) {
            throw new CarteBleueRefusee('Ce budget n’existe pas ou est fermé.');
        }

        // La réponse s'est perdue (mauvais réseau) et le déclarant a rappuyé : la dépense est déjà là.
        $deja = DepenseCb::where('carte_id', $carte->id)->where('declarant_pg_id', $declarant->id)->whereNull('annulee_le')
            ->where('montant_centimes', $montantCentimes)->whereDate('depense_le', $jour)
            ->where('commercant', $commercant)->where('motif', $motif)->value('id');
        if ($deja) {
            throw new CarteBleueRefusee("Cette dépense est déjà déclarée (n° $deja). Si tu as payé deux fois la même chose, change le motif.");
        }

        return DB::transaction(function () use ($declarant, $montantCentimes, $jour, $commercant, $motif, $budgetId, $fichier, $ticketPerdu, $motifPerdu, $carte) {
            $depense = DepenseCb::create([
                'carte_id' => $carte->id,
                'declarant_pg_id' => $declarant->id,
                'montant_centimes' => $montantCentimes,
                'depense_le' => $jour->toDateString(),
                'commercant' => $commercant,
                'motif' => $motif,
                'budget_id' => $budgetId,
            ]);
            $this->justificatifs->joindreADepense($declarant, $depense, $fichier, $fichier ? $montantCentimes : null, $ticketPerdu, $motifPerdu);
            Historique::noter('carte_bleue.depense_declaree', $depense, ['montant' => $montantCentimes], $declarant->id);

            return $depense;
        });
    }

    /** Remplace la pièce (après un « à refaire », par exemple). */
    public function remplacerLaPiece(Pg $par, DepenseCb $depense, ?UploadedFile $fichier, ?int $ttcCentimes, bool $ticketPerdu, ?string $motifPerdu): Justificatif
    {
        $this->exigerAuteurOuGestion($par, $depense);
        if ($depense->annulee_le !== null) {
            throw new CarteBleueRefusee('Cette dépense est retirée : rétablis-la d’abord.');
        }

        return $this->justificatifs->joindreADepense($par, $depense, $fichier, $ttcCentimes, $ticketPerdu, $motifPerdu);
    }

    /** Retire une dépense déclarée par erreur (elle ne compte plus). Se rétablit. */
    public function retirer(Pg $par, DepenseCb $depense): void
    {
        $this->exigerAuteurOuGestion($par, $depense);

        DB::transaction(function () use ($par, $depense) {
            $depense = DepenseCb::whereKey($depense->id)->lockForUpdate()->firstOrFail();
            if ($depense->annulee_le !== null) {
                throw new CarteBleueRefusee('Cette dépense est déjà retirée.');
            }
            if (LigneReleve::where('depense_cb_id', $depense->id)->exists()) {
                throw new CarteBleueRefusee('Cette dépense est rapprochée d’une ligne du relevé : défais d’abord le rapprochement.');
            }
            if (Justificatif::where('depense_cb_id', $depense->id)->where('statut', StatutJustificatif::Verifie->value)->exists()) {
                throw new CarteBleueRefusee('La pièce est déjà vérifiée : demande au trésorier d’annuler sa vérification.');
            }
            $depense->update(['annulee_le' => now()]);
            Historique::noter('carte_bleue.depense_retiree', $depense, [], $par->id);
        });
    }

    public function retablir(Pg $par, DepenseCb $depense): void
    {
        $this->exigerAuteurOuGestion($par, $depense);

        DB::transaction(function () use ($par, $depense) {
            $depense = DepenseCb::whereKey($depense->id)->lockForUpdate()->firstOrFail();
            if ($depense->annulee_le === null) {
                throw new CarteBleueRefusee('Cette dépense n’est pas retirée.');
            }
            $depense->update(['annulee_le' => null]);
            Historique::noter('carte_bleue.depense_retablie', $depense, [], $par->id);
        });
    }

    private function exigerAuteurOuGestion(Pg $pg, DepenseCb $depense): void
    {
        // Le déclarant garde la main sur sa dépense, même après avoir rendu la carte.
        if ($depense->declarant_pg_id !== $pg->id) {
            $this->exigerGestion($pg);
        }
    }

    /**
     * Les harpag's de l'asso voient toutes les dépenses (c'est leur compta) ;
     * le PG à qui on a seulement prêté la carte ne voit que les siennes.
     */
    public function voitToutesLesDepenses(Pg $pg): bool
    {
        return $this->peutGerer($pg)
            || $this->justificatifs->roleDeVerification($pg, Entite::Asso, Permission::DeclarerDepenseCb) !== null;
    }

    /**
     * Les dépenses déclarées, celles de `$declarant` seulement s'il est donné.
     *
     * @return Collection<int, DepenseCb>
     */
    public function depenses(?CarbonInterface $debut = null, ?CarbonInterface $fin = null, bool $avecRetirees = true, ?Pg $declarant = null): Collection
    {
        return DepenseCb::with('declarant', 'budget', 'justificatif', 'ligne', 'carte')
            ->when($declarant, fn ($q) => $q->where('declarant_pg_id', $declarant->id))
            ->when($debut, fn ($q) => $q->where('depense_le', '>=', $debut->toDateString()))
            ->when($fin, fn ($q) => $q->where('depense_le', '<=', $fin->toDateString()))
            ->when(! $avecRetirees, fn ($q) => $q->whereNull('annulee_le'))
            ->orderByDesc('depense_le')->orderByDesc('id')
            ->get();
    }

    // --- Budgets ------------------------------------------------------------------------------------------

    public function creerBudget(Pg $par, string $intitule, int $montantCentimes, ?string $debut = null, ?string $fin = null): BudgetCb
    {
        $this->exigerGestion($par);
        $this->controlerBudget($intitule, $montantCentimes, $debut, $fin);

        $budget = BudgetCb::create(['intitule' => trim($intitule), 'montant_centimes' => $montantCentimes, 'debut' => $debut ?: null, 'fin' => $fin ?: null]);
        Historique::noter('carte_bleue.budget_cree', $budget, ['montant' => $montantCentimes], $par->id);

        return $budget;
    }

    public function modifierBudget(Pg $par, BudgetCb $budget, string $intitule, int $montantCentimes, ?string $debut = null, ?string $fin = null): void
    {
        $this->exigerGestion($par);
        $this->controlerBudget($intitule, $montantCentimes, $debut, $fin);

        $avant = ['intitule' => $budget->intitule, 'montant' => $budget->montant_centimes];
        $budget->update(['intitule' => trim($intitule), 'montant_centimes' => $montantCentimes, 'debut' => $debut ?: null, 'fin' => $fin ?: null]);
        Historique::noter('carte_bleue.budget_modifie', $budget, ['avant' => $avant, 'montant' => $montantCentimes], $par->id);
    }

    /** Ferme ou rouvre un budget (il ne se supprime pas : ses dépenses y restent rattachées). */
    public function basculerBudget(Pg $par, BudgetCb $budget): void
    {
        $this->exigerGestion($par);
        $budget->refresh();
        $budget->update(['actif' => ! $budget->actif]);
        Historique::noter($budget->actif ? 'carte_bleue.budget_rouvert' : 'carte_bleue.budget_ferme', $budget, [], $par->id);
    }

    private function controlerBudget(string $intitule, int $montantCentimes, ?string $debut, ?string $fin): void
    {
        if (mb_strlen(trim($intitule)) < 2 || mb_strlen(trim($intitule)) > 120) {
            throw new CarteBleueRefusee('Donne un nom au budget (120 caractères au plus).');
        }
        if ($montantCentimes <= 0) {
            throw new CarteBleueRefusee('Saisis le montant prévu (exemple : 500,00).');
        }
        if ($debut && $fin && $fin < $debut) {
            throw new CarteBleueRefusee('La fin du budget est avant son début.');
        }
    }

    /**
     * Pour chaque budget : prévu, consommé (dépenses non retirées), reste.
     *
     * @return Collection<int, array{budget: BudgetCb, consomme: int, reste: int, depasse: bool}>
     */
    public function bilanDesBudgets(): Collection
    {
        $consomme = DepenseCb::whereNull('annulee_le')->whereNotNull('budget_id')
            ->selectRaw('budget_id, SUM(montant_centimes) AS total')->groupBy('budget_id')->pluck('total', 'budget_id');

        return BudgetCb::query()->orderByDesc('actif')->orderBy('intitule')->get()
            ->map(function (BudgetCb $b) use ($consomme) {
                $c = (int) ($consomme[$b->id] ?? 0);

                return ['budget' => $b, 'consomme' => $c, 'reste' => $b->montant_centimes - $c, 'depasse' => $c > $b->montant_centimes];
            });
    }

    // --- Relevé bancaire -------------------------------------------------------------------------------------------

    /** Le modèle téléchargeable de l'import du relevé (règle 14 d'AGENTS.md). */
    public static function modeleReleveCsv(): string
    {
        return "\u{FEFF}".implode(';', ['Date', 'Libellé', 'Montant'])."\r\n"
            .implode(';', ['11/12/2026', 'CB METRO CLUNY', '-54,20'])."\r\n";
    }

    /**
     * Lit un relevé sans rien enregistrer. Colonnes : Date, Libellé, Montant
     * (négatif = débit) ; ou Débit / Crédit. Les crédits sont ignorés.
     *
     * @return array{lignes: list<array{numero: int, date: string, libelle: string, montant: int, cle: string, deja: bool}>, erreurs: list<string>, credits: int}
     */
    public function apercuReleve(string $contenu, ?int $carteId = null): array
    {
        $lues = LecteurTableur::lireCsv($contenu);
        $lignes = [];
        $erreurs = [];
        $credits = 0;
        $rangs = [];

        foreach ($lues as $i => $l) {
            $numero = $i + 2;
            $libelle = trim((string) ($l['libelle'] ?? $l['libelle_operation'] ?? $l['intitule'] ?? ''));

            $date = $this->lireDate((string) ($l['date'] ?? $l['date_operation'] ?? ''));
            if ($date === null) {
                $erreurs[] = "Ligne $numero : date illisible (exemple : 11/12/2026).";

                continue;
            }
            if ($libelle === '') {
                $erreurs[] = "Ligne $numero : libellé vide.";

                continue;
            }

            if (isset($l['debit']) || isset($l['credit'])) {
                $debit = trim((string) ($l['debit'] ?? ''));
                $credit = trim((string) ($l['credit'] ?? ''));
                // Certaines banques remplissent les deux colonnes : « 0,00 » d'un côté, le montant de l'autre.
                if (($debit === '' || Montant::lire($debit) === 0) && $credit !== '') {
                    $credits++;

                    continue;
                }
                $montant = Montant::lire($debit);
                $montant = $montant === null ? null : abs($montant);
            } else {
                // « +150,00 » : le signe que des banques mettent devant un crédit.
                $montant = Montant::lire(ltrim((string) ($l['montant'] ?? ''), '+ '));
                if ($montant !== null && $montant >= 0) {
                    $credits++;

                    continue;
                }
                $montant = $montant === null ? null : -$montant;
            }
            if ($montant === null || $montant === 0) {
                $erreurs[] = "Ligne $numero : montant illisible (exemple : -54,20).";

                continue;
            }

            $base = $date.'|'.mb_strtolower($libelle).'|'.$montant;
            $rangs[$base] = ($rangs[$base] ?? 0) + 1;
            $cle = sha1($carteId.'|'.$base.'|'.$rangs[$base]);

            $lignes[] = ['numero' => $numero, 'date' => $date, 'libelle' => mb_substr($libelle, 0, 200), 'montant' => $montant, 'cle' => $cle, 'deja' => false];
        }

        if ($lues === []) {
            $erreurs[] = 'Le fichier est vide : utilise le modèle (Date, Libellé, Montant).';
        } elseif ($lignes === [] && $credits === 0 && $erreurs === []) {
            $erreurs[] = 'Aucune ligne lisible.';
        }

        $connues = LigneReleve::whereIn('cle', array_column($lignes, 'cle'))->pluck('cle')->flip();
        foreach ($lignes as &$ligne) {
            $ligne['deja'] = isset($connues[$ligne['cle']]);
        }

        return ['lignes' => $lignes, 'erreurs' => $erreurs, 'credits' => $credits];
    }

    private function lireDate(string $texte): ?string
    {
        $texte = trim($texte);
        foreach (['d/m/Y', 'Y-m-d', 'd-m-Y', 'd/m/y'] as $format) {
            try {
                $d = Carbon::createFromFormat('!'.$format, $texte);
            } catch (\Throwable) {
                continue;
            }
            if ($d && $d->format($format) === $texte) {
                return $d->toDateString();
            }
        }

        return null;
    }

    /**
     * Importe un relevé : tout ou rien, les lignes déjà connues sont sautées
     * (deux relevés peuvent se chevaucher), puis rapprochement automatique.
     *
     * @throws CarteBleueRefusee
     */
    public function importerReleve(Pg $par, string $contenu, string $nomFichier, ?int $carteId = null): ReleveBancaire
    {
        $this->exigerGestion($par);
        $carte = $this->carteChoisie($carteId);

        $apercu = $this->apercuReleve($contenu, $carte->id);
        if ($apercu['erreurs'] !== []) {
            throw new CarteBleueRefusee('Le relevé contient des erreurs : corrige le fichier puis recommence.');
        }
        $empreinte = hash('sha256', $carte->id.'|'.$contenu);
        if (ReleveBancaire::where('empreinte', $empreinte)->exists()) {
            throw new CarteBleueRefusee('Ce fichier a déjà été importé.');
        }
        if ($apercu['lignes'] === []) {
            throw new CarteBleueRefusee('Aucun débit dans ce fichier : un débit s’écrit avec un signe moins (-54,20), ou dans une colonne « Débit ».');
        }
        $nouvelles = array_values(array_filter($apercu['lignes'], fn ($l) => ! $l['deja']));
        if ($nouvelles === []) {
            throw new CarteBleueRefusee('Rien de nouveau : toutes les lignes de débit sont déjà importées.');
        }

        $releve = DB::transaction(function () use ($par, $nomFichier, $empreinte, $nouvelles, $apercu, $carte) {
            $releve = ReleveBancaire::create([
                'carte_id' => $carte->id,
                'nom_fichier' => mb_substr($nomFichier, 0, 150),
                'empreinte' => $empreinte,
                'importe_par_pg_id' => $par->id,
                'nombre_lignes' => count($nouvelles),
                'nombre_ignorees' => $apercu['credits'] + count($apercu['lignes']) - count($nouvelles),
            ]);
            foreach ($nouvelles as $l) {
                LigneReleve::create(['carte_id' => $carte->id, 'releve_id' => $releve->id, 'date' => $l['date'], 'libelle' => $l['libelle'], 'montant_centimes' => $l['montant'], 'cle' => $l['cle']]);
            }
            Historique::noter('carte_bleue.releve_importe', $releve, ['lignes' => count($nouvelles)], $par->id);

            return $releve;
        });

        $this->rapprocher($par);

        return $releve;
    }

    /**
     * Rapproche chaque débit sans dépense d'une dépense déclarée : même
     * montant, date à moins de `carte_bleue.tolerance_jours`, la plus proche
     * d'abord. Une dépense ne sert qu'une fois, et un rapprochement défait à la
     * main ne revient pas. Renvoie le nombre de rapprochements.
     */
    public function rapprocher(Pg $par): int
    {
        $this->exigerGestion($par);
        $tolerance = (int) Reglages::valeur('carte_bleue.tolerance_jours');

        return DB::transaction(function () use ($par, $tolerance) {
            $libres = DepenseCb::whereNull('annulee_le')->whereDoesntHave('ligne')->orderBy('id')->lockForUpdate()->get()
                ->groupBy(fn (DepenseCb $d) => $d->carte_id.'|'.$d->montant_centimes);

            // Tous les couples possibles, puis les plus proches en date d'abord : prises une par une,
            // les lignes du début du relevé volaient la dépense faite le jour même d'une autre ligne.
            $couples = [];
            foreach (LigneReleve::whereNull('depense_cb_id')->orderBy('date')->orderBy('id')->get() as $ligne) {
                foreach ($libres->get($ligne->carte_id.'|'.$ligne->montant_centimes, []) as $depense) {
                    $ecart = (int) abs($depense->depense_le->diffInDays($ligne->date, false));
                    // Un rapprochement défait à la main ne revient pas tout seul.
                    if ($ecart <= $tolerance && $ligne->depense_refusee_id !== $depense->id) {
                        $couples[] = ['ecart' => $ecart, 'ligne' => $ligne, 'depense' => $depense->id];
                    }
                }
            }
            usort($couples, fn (array $a, array $b) => $a['ecart'] <=> $b['ecart']);

            $prises = [];
            $n = 0;
            foreach ($couples as $c) {
                if ($c['ligne']->depense_cb_id === null && ! isset($prises[$c['depense']])) {
                    $c['ligne']->update(['depense_cb_id' => $c['depense'], 'rapprochee_auto' => true]);
                    $prises[$c['depense']] = true;
                    $n++;
                }
            }
            if ($n > 0) {
                Historique::noter('carte_bleue.rapprochement_auto', null, ['rapprochements' => $n], $par->id);
            }

            return $n;
        });
    }

    /** Rapprochement à la main (montant différent possible : l'écart est signalé). */
    public function rapprocherAMain(Pg $par, LigneReleve $ligne, DepenseCb $depense): void
    {
        $this->exigerGestion($par);

        DB::transaction(function () use ($par, $ligne, $depense) {
            $ligne = LigneReleve::whereKey($ligne->id)->lockForUpdate()->firstOrFail();
            if ($ligne->depense_cb_id !== null) {
                throw new CarteBleueRefusee('Cette ligne est déjà rapprochée.');
            }
            if ($depense->carte_id !== $ligne->carte_id) {
                throw new CarteBleueRefusee('Cette dépense a été faite avec une autre carte que cette ligne du relevé.');
            }
            if ($depense->annulee_le !== null || LigneReleve::where('depense_cb_id', $depense->id)->exists()) {
                throw new CarteBleueRefusee('Cette dépense est retirée ou déjà rapprochée d’une autre ligne.');
            }
            $ligne->update(['depense_cb_id' => $depense->id, 'rapprochee_auto' => false]);
            Historique::noter('carte_bleue.rapprochement_manuel', $ligne, ['depense' => $depense->id], $par->id);
        });
    }

    public function defaireLeRapprochement(Pg $par, LigneReleve $ligne): void
    {
        $this->exigerGestion($par);
        if ($ligne->depense_cb_id === null) {
            throw new CarteBleueRefusee('Cette ligne n’est pas rapprochée.');
        }
        $depense = $ligne->depense_cb_id;
        $ligne->update(['depense_cb_id' => null, 'depense_refusee_id' => $depense, 'rapprochee_auto' => false]);
        Historique::noter('carte_bleue.rapprochement_defait', $ligne, ['depense' => $depense], $par->id);
    }

    /**
     * Ce qui cloche : débits sans dépense déclarée, dépenses absentes du
     * relevé (assez anciennes pour y figurer), montants différents.
     *
     * @return array{sans_depense: Collection<int, LigneReleve>, absentes_du_releve: Collection<int, DepenseCb>, ecarts: Collection<int, LigneReleve>}
     */
    public function anomalies(): array
    {
        $tolerance = (int) Reglages::valeur('carte_bleue.tolerance_jours');

        return [
            'sans_depense' => LigneReleve::whereNull('depense_cb_id')->orderByDesc('date')->orderByDesc('id')->get(),
            'absentes_du_releve' => DepenseCb::with('declarant')->whereNull('annulee_le')->whereDoesntHave('ligne')
                ->where('depense_le', '<=', Horloge::local(now())->subDays($tolerance + 1)->toDateString())->orderByDesc('depense_le')->get(),
            'ecarts' => LigneReleve::with('depense')->whereNotNull('depense_cb_id')
                ->whereHas('depense', fn ($q) => $q->whereColumn('depenses_cb.montant_centimes', '<>', 'lignes_releve.montant_centimes'))
                ->orderByDesc('date')->get(),
        ];
    }

    /**
     * Les dépenses à proposer pour rapprocher une ligne à la main : celles de la
     * même carte (les autres sont refusées), les plus proches en date. Proposer
     * tout à chaque ligne faisait une page de dizaines de mégaoctets.
     *
     * @param  Collection<int, DepenseCb>  $libres
     * @return Collection<int, DepenseCb>
     */
    public function depensesAProposer(LigneReleve $ligne, Collection $libres): Collection
    {
        return $libres->where('carte_id', $ligne->carte_id)
            ->sortBy(fn (DepenseCb $d) => abs($d->depense_le->getTimestamp() - $ligne->date->getTimestamp()))
            ->take(self::DEPENSES_PROPOSEES)
            ->sortByDesc('depense_le')
            ->values();
    }

    /** Les dépenses ni retirées ni rapprochées. @return Collection<int, DepenseCb> */
    public function depensesLibres(): Collection
    {
        return DepenseCb::whereNull('annulee_le')->whereDoesntHave('ligne')->orderByDesc('depense_le')->get();
    }

    /** @return Collection<int, LigneReleve> */
    public function lignesDuReleve(?CarbonInterface $debut = null, ?CarbonInterface $fin = null): Collection
    {
        return LigneReleve::with('depense', 'carte')
            ->when($debut, fn ($q) => $q->where('date', '>=', $debut->toDateString()))
            ->when($fin, fn ($q) => $q->where('date', '<=', $fin->toDateString()))
            ->orderByDesc('date')->orderByDesc('id')->get();
    }

    // --- Exports -------------------------------------------------------------------------------------------------------

    public function csvDepenses(?CarbonInterface $debut = null, ?CarbonInterface $fin = null): string
    {
        $csv = EcritureCsv::entete(['N°', 'Carte', 'Date', 'Commerçant', 'Motif', 'Budget', 'Montant payé (€)', 'Déclaré par', 'Retirée', 'Pièce', 'Ticket perdu', 'TTC de la pièce (€)', 'Motif ticket perdu', 'Relevé : date', 'Relevé : libellé', 'Rapprochement', 'Fichier']);

        foreach ($this->depenses($debut, $fin) as $d) {
            $j = $d->justificatif;
            $csv .= EcritureCsv::ligne([
                $d->id,
                $d->carte?->nom,
                $d->depense_le->format('d/m/Y'),
                $d->commercant,
                $d->motif,
                $d->budget?->intitule,
                EcritureCsv::euros($d->montant_centimes),
                $d->declarant->nomAffiche(),
                $d->annulee_le ? 'oui' : 'non',
                $j?->statut->libelle(),
                $j?->ticket_perdu ? 'oui' : 'non',
                $j?->montant_ttc_centimes !== null ? EcritureCsv::euros($j->montant_ttc_centimes) : '',
                $j?->ticket_perdu ? $j->motif_perdu : '',
                $d->ligne?->date->format('d/m/Y'),
                $d->ligne?->libelle,
                $d->ligne ? ($d->ligne->montant_centimes === $d->montant_centimes ? 'Rapprochée' : 'Écart de montant') : 'Absente du relevé',
                $this->nomDansLArchive($d),
            ]);
        }

        return $csv;
    }

    public function csvReleve(?CarbonInterface $debut = null, ?CarbonInterface $fin = null): string
    {
        $csv = EcritureCsv::entete(['Carte', 'Date', 'Libellé', 'Montant débité (€)', 'État', 'Dépense n°', 'Commerçant', 'Montant déclaré (€)', 'Motif']);

        foreach ($this->lignesDuReleve($debut, $fin) as $l) {
            $d = $l->depense;
            $csv .= EcritureCsv::ligne([
                $l->carte?->nom,
                $l->date->format('d/m/Y'),
                $l->libelle,
                EcritureCsv::euros($l->montant_centimes),
                $d ? ($d->montant_centimes === $l->montant_centimes ? 'Justifiée' : 'Écart de montant') : 'Sans justification',
                $d?->id,
                $d?->commercant,
                $d ? EcritureCsv::euros($d->montant_centimes) : '',
                $d?->motif,
            ]);
        }

        return $csv;
    }

    /** @return Collection<int, DepenseCb> les dépenses de la période (retirées exclues) dont la pièce est un fichier */
    public function piecesAvecFichier(CarbonInterface $debut, CarbonInterface $fin): Collection
    {
        return $this->depenses($debut, $fin, false)->filter(fn (DepenseCb $d) => $d->justificatif && $this->justificatifs->chemin($d->justificatif) !== null);
    }

    /**
     * Les pièces des dépenses de la période + le CSV, en ZIP. Renvoie un
     * fichier temporaire à supprimer après l'envoi, ou null sans aucune pièce.
     */
    public function archive(CarbonInterface $debut, CarbonInterface $fin): ?string
    {
        $pieces = $this->piecesAvecFichier($debut, $fin);
        if ($pieces->isEmpty()) {
            return null;
        }

        $temporaire = tempnam(sys_get_temp_dir(), 'cartebleue');
        $zip = new ZipArchive;
        $zip->open($temporaire, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('depenses.csv', $this->csvDepenses($debut, $fin));
        $zip->addFromString('releve.csv', $this->csvReleve($debut, $fin));
        foreach ($pieces as $d) {
            $zip->addFile($this->justificatifs->chemin($d->justificatif), $this->nomDansLArchive($d));
            // Une photo ou un PDF est déjà compressé.
            $zip->setCompressionName($this->nomDansLArchive($d), ZipArchive::CM_STORE);
        }
        $zip->close();

        return $temporaire;
    }

    /** « carte-bleue/2026-12-11-depense-5.jpg » */
    public function nomDansLArchive(DepenseCb $d): string
    {
        $fichier = $d->justificatif?->fichier;

        return $fichier ? 'carte-bleue/'.$d->depense_le->format('Y-m-d').'-depense-'.$d->id.'.'.pathinfo($fichier, PATHINFO_EXTENSION) : '';
    }
}
