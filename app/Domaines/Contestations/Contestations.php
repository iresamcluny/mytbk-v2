<?php

namespace App\Domaines\Contestations;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\AnnulationsDuTresorier;
use App\Domaines\Argent\BuquageLigne;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Exceptions\OperationRefusee;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Caisse\BuquageRefuse;
use App\Domaines\Caisse\Buqueur;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Permission;
use App\Domaines\Historique\Historique;
use App\Domaines\Pians\Pians;
use App\Domaines\Reglages\Reglages;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Contester un buquage (§ 3.12) :
 *
 * - le PG conteste un de ses buquages (caisse ou « Harpag's (service) »), ou le
 *   zident d'un service conteste un buquage fait par les harpag's pour son
 *   service (§ 4.1) ;
 * - la demande va au **trésorier de l'entité** du compte (permission
 *   Tresorerie), avec le buquage, le serveur et le motif ;
 * - **réponse sous 7 jours** (réglage) : le demandeur est prévenu par mail et
 *   lit la réponse dans MyTBK ; une contestation sans réponse passée l'échéance
 *   est « en retard » ;
 * - **acceptée** : la correction est une contre-écriture (le stock revient si
 *   c'est une conso de caisse) ; **refusée** : un motif est obligatoire, et le
 *   trésorier peut rouvrir ; le demandeur peut **retirer** tant qu'il n'y a pas
 *   de réponse.
 *
 * Une contestation ne touche jamais le journal sans l'acceptation du trésorier.
 */
class Contestations
{
    public function __construct(private Journal $journal, private Buqueur $buqueur, private AnnulationsDuTresorier $annulations) {}

    // --- Qui peut quoi -----------------------------------------------------------------------------

    public function estTresorier(Pg $pg, Entite $entite): bool
    {
        return $pg->aLaPermission(Permission::Tresorerie, entite: $entite);
    }

    /** @return list<Entite> */
    public function entitesDuTresorier(Pg $pg): array
    {
        return array_values(array_filter(Entite::cases(), fn (Entite $e) => $this->estTresorier($pg, $e)));
    }

    public static function estContestable(Mouvement $m): bool
    {
        return in_array($m->type, [TypeMouvement::Conso, TypeMouvement::BuquageService], true) && $m->montant_centimes < 0;
    }

    /** Le PG débité, ou le zident du service d'un buquage de harpag's. */
    public function peutContester(Pg $pg, Mouvement $m): bool
    {
        if ($m->pg_id === $pg->id) {
            return true;
        }

        return $m->type === TypeMouvement::BuquageService
            && $m->pians_id !== null
            && ($service = Pians::find($m->pians_id)) !== null
            && $pg->aLaPermission(Permission::ContesterPourLeService, $service);
    }

    private function estAnnule(Mouvement $m): bool
    {
        return Mouvement::de($m->entite)->where('annule_mouvement_id', $m->id)->exists();
    }

    // --- Contester ---------------------------------------------------------------------------------------

    /** @throws ContestationRefusee */
    public function contester(Pg $demandeur, Entite $entite, int $mouvementId, string $motif): Contestation
    {
        $m = Mouvement::de($entite)->find($mouvementId);
        if (! $m || ! $this->peutContester($demandeur, $m)) {
            throw new ContestationRefusee('Tu ne peux pas contester ce buquage.');
        }
        if (! self::estContestable($m)) {
            throw new ContestationRefusee('On ne conteste qu’un buquage (en caisse ou pour un service).');
        }
        if ($this->estAnnule($m)) {
            throw new ContestationRefusee('Ce buquage a déjà été annulé.');
        }
        $jours = (int) Reglages::valeur('contestations.delai_jours');
        if ($m->effectue_le->lt(now()->subDays($jours))) {
            throw new ContestationRefusee("Ce buquage date de plus de $jours jours : voir le trésorier.");
        }
        $motif = trim($motif);
        if (mb_strlen($motif) < 5 || mb_strlen($motif) > 300) {
            throw new ContestationRefusee('Explique ce qui ne va pas (5 à 300 caractères).');
        }

        try {
            $contestation = Contestation::create([
                'entite' => $entite,
                'mouvement_id' => $m->id,
                'cle_unique' => $entite->value.'-'.$m->id,
                'pg_id' => $m->pg_id,
                'demandeur_pg_id' => $demandeur->id,
                'pians_id' => $m->pians_id,
                'operateur_pg_id' => $m->operateur_pg_id,
                'montant_centimes' => -$m->montant_centimes,
                'description' => $this->decrire($m),
                'motif' => $motif,
                'statut' => StatutContestation::Ouverte,
                'echeance_le' => now()->addDays((int) Reglages::valeur('contestations.delai_reponse_jours')),
            ]);
        } catch (UniqueConstraintViolationException) {
            throw new ContestationRefusee('Ce buquage est déjà contesté : tu peux suivre la réponse.');
        }

        Historique::noter('contestation.ouverte', $contestation, ['entite' => $entite->value, 'mouvement' => $m->id], $demandeur->id);
        $this->prevenir($this->tresoriers($entite), new ContestationRecueNotification($contestation->id, $contestation->montant_centimes, $entite->libelle()));

        return $contestation;
    }

    /** Ce qui a été buqué : le motif, sinon les consos (un buquage de caisse n'a pas de motif). */
    private function decrire(Mouvement $m): string
    {
        $texte = $m->motif ?: $m->lignes()->get()->map(fn ($l) => $l->quantite.' × '.$l->libelle)->join(', ');

        return mb_substr($texte ?: $m->type->libelle(), 0, 255);
    }

    /** Retour en arrière : le demandeur retire sa demande tant qu'il n'y a pas de réponse. */
    public function retirer(Pg $pg, Contestation $contestation): void
    {
        if ($contestation->demandeur_pg_id !== $pg->id) {
            throw new ContestationRefusee('Seul le demandeur retire sa contestation.');
        }

        $this->decider($contestation, StatutContestation::Ouverte, function (Contestation $c) use ($pg) {
            $c->update(['statut' => StatutContestation::Retiree, 'cle_unique' => null, 'traitee_le' => now()]);
            Historique::noter('contestation.retiree', $c, [], $pg->id);
        });
    }

    // --- Le trésorier répond ------------------------------------------------------------------------------------

    /**
     * Accepte : contre-écriture du buquage (ou, s'il a déjà été annulé entre-temps,
     * on le constate sans écrire une seconde fois).
     *
     * @throws ContestationRefusee
     */
    public function accepter(Pg $tresorier, Contestation $contestation, ?string $reponse = null): void
    {
        $this->exigerTresorier($tresorier, $contestation);
        // Même règle que pour toute annulation du trésorier : jamais sur son propre compte.
        if ($contestation->pg_id === $tresorier->id) {
            throw new ContestationRefusee('Pas sur ton propre compte : demande à un autre trésorier.');
        }
        $reponse = $this->reponse($reponse, false);

        $this->decider($contestation, StatutContestation::Ouverte, function (Contestation $c) use ($tresorier, $reponse) {
            $m = Mouvement::de($c->entite)->findOrFail($c->mouvement_id);
            $motifAnnulation = "Contestation n° {$c->id} acceptée";

            $existante = Mouvement::de($c->entite)->where('annule_mouvement_id', $m->id)->first();
            if ($existante) {
                $annulation = $existante;
            } elseif ($this->annulations->commandeEnCours($m)) {
                // Même règle que dans l'historique des comptes : rembourser ici laisserait la commande continuer, sans plus pouvoir l'annuler.
                throw new ContestationRefusee('Commande pas encore retirée ou livrée : le service annule la commande elle-même (elle est alors remboursée), puis tu réponds ici.');
            } else {
                try {
                    $annulation = ($m->type === TypeMouvement::Conso && $m->canal === Canal::Caisse)
                        ? $this->buqueur->annuler($m, $tresorier, $motifAnnulation)
                        : $this->journal->annuler($m, Canal::Tresorerie, $tresorier->id, $motifAnnulation);
                } catch (OperationRefusee|BuquageRefuse $e) {
                    throw new ContestationRefusee($e->getMessage());
                }
                // Même règle que l'annulation depuis l'historique des comptes : un achat remboursé revient en stock.
                $this->annulations->rendreLeStock($m);
            }

            $c->update(['statut' => StatutContestation::Acceptee, 'reponse' => $reponse, 'traitee_par_pg_id' => $tresorier->id, 'traitee_le' => now(), 'contre_ecriture_id' => $annulation->id]);
            Historique::noter('contestation.acceptee', $c, ['contre_ecriture' => $annulation->id], $tresorier->id);
        });

        $this->prevenir(collect([Pg::find($contestation->demandeur_pg_id)]), new ContestationTraiteeNotification(StatutContestation::Acceptee));
    }

    /** @throws ContestationRefusee */
    public function refuser(Pg $tresorier, Contestation $contestation, string $reponse): void
    {
        $this->exigerTresorier($tresorier, $contestation);
        $reponse = $this->reponse($reponse, true);

        $this->decider($contestation, StatutContestation::Ouverte, function (Contestation $c) use ($tresorier, $reponse) {
            $c->update(['statut' => StatutContestation::Refusee, 'reponse' => $reponse, 'traitee_par_pg_id' => $tresorier->id, 'traitee_le' => now()]);
            Historique::noter('contestation.refusee', $c, [], $tresorier->id);
        });

        $this->prevenir(collect([Pg::find($contestation->demandeur_pg_id)]), new ContestationTraiteeNotification(StatutContestation::Refusee));
    }

    /** Retour en arrière sur un refus : la contestation revient « en attente », avec une nouvelle échéance. */
    public function rouvrir(Pg $tresorier, Contestation $contestation): void
    {
        $this->exigerTresorier($tresorier, $contestation);

        $this->decider($contestation, StatutContestation::Refusee, function (Contestation $c) use ($tresorier) {
            $c->update([
                'statut' => StatutContestation::Ouverte,
                'reponse' => null,
                'traitee_par_pg_id' => null,
                'traitee_le' => null,
                'echeance_le' => now()->addDays((int) Reglages::valeur('contestations.delai_reponse_jours')),
            ]);
            Historique::noter('contestation.rouverte', $c, [], $tresorier->id);
        });
    }

    private function reponse(?string $texte, bool $obligatoire): ?string
    {
        $texte = trim((string) $texte);
        if ($obligatoire && $texte === '') {
            throw new ContestationRefusee('Une réponse est obligatoire pour refuser : le PG la lira.');
        }
        if (mb_strlen($texte) > 500) {
            throw new ContestationRefusee('La réponse est trop longue (500 caractères au plus).');
        }

        return $texte === '' ? null : $texte;
    }

    private function exigerTresorier(Pg $pg, Contestation $contestation): void
    {
        if (! $this->estTresorier($pg, $contestation->entite)) {
            throw new ContestationRefusee("Seul le trésorier du compte {$contestation->entite->libelle()} répond aux contestations.");
        }
    }

    /** Fait passer la contestation d'un état à un autre, une seule fois (la ligne est verrouillée). */
    private function decider(Contestation $contestation, StatutContestation $attendu, callable $action): void
    {
        DB::transaction(function () use ($contestation, $attendu, $action) {
            $verrouillee = Contestation::whereKey($contestation->id)->lockForUpdate()->firstOrFail();
            if ($verrouillee->statut !== $attendu) {
                throw new ContestationRefusee("Cette contestation est déjà « {$verrouillee->statut->libelle()} ».");
            }
            $action($verrouillee);
        });
        $contestation->refresh();
    }

    // --- Lire ----------------------------------------------------------------------------------------------------------

    /** @return Collection<int, Contestation> les contestations d'un trésorier pour une entité, les plus urgentes d'abord */
    public function aTraiter(Entite $entite): Collection
    {
        return Contestation::with('compte', 'demandeur', 'operateur', 'pians')->where('entite', $entite->value)
            ->where('statut', StatutContestation::Ouverte->value)->orderBy('echeance_le')->get();
    }

    /** @return Collection<int, Contestation> */
    public function traitees(Entite $entite, int $limite = 30): Collection
    {
        return Contestation::with('compte', 'demandeur', 'pians', 'traiteePar')->where('entite', $entite->value)
            ->whereIn('statut', [StatutContestation::Acceptee->value, StatutContestation::Refusee->value])
            ->latest('traitee_le')->limit($limite)->get();
    }

    /** @return Collection<int, Contestation> */
    public function duDemandeur(Pg $pg): Collection
    {
        return Contestation::with('pians')->where('demandeur_pg_id', $pg->id)->orderByDesc('id')->limit(50)->get();
    }

    /**
     * Parmi ces mouvements du PG, ceux qu'il peut encore contester (clés « entité-mouvement »).
     *
     * @param  Collection<int, Mouvement>  $mouvements
     * @param  Collection<string, int>  $annules  voir HistoriqueDuPg::annules
     * @return Collection<string, int>
     */
    public function contestablesParmi(Collection $mouvements, Collection $annules): Collection
    {
        $limite = now()->subDays((int) Reglages::valeur('contestations.delai_jours'));
        $contestes = $this->dejaContestes($mouvements);

        return $mouvements->filter(fn (Mouvement $m) => self::estContestable($m) && $m->effectue_le->gte($limite))
            ->map(fn (Mouvement $m) => $m->entite->value.'-'.$m->id)
            ->reject(fn (string $cle) => isset($annules[$cle]) || isset($contestes[$cle]))
            ->values()->flip();
    }

    /**
     * Les buquages du PG qu'il peut contester : ses débits de caisse et de
     * harpag's des derniers jours, non annulés, sur les deux comptes.
     *
     * @return Collection<int, Mouvement>
     */
    public function buquagesContestables(Pg $pg, int $limite = 15): Collection
    {
        $jours = (int) Reglages::valeur('contestations.delai_jours');
        $tous = collect();

        foreach (Entite::cases() as $entite) {
            $tous = $tous->concat(
                Mouvement::de($entite)->where('pg_id', $pg->id)
                    ->whereIn('type', [TypeMouvement::Conso->value, TypeMouvement::BuquageService->value])
                    ->where('effectue_le', '>=', now()->subDays($jours))
                    ->whereNotExists(fn ($q) => $q->from('mouvements as a')->whereColumn('a.annule_mouvement_id', 'mouvements.id'))
                    ->orderByDesc('id')->limit($limite)->get()
            );
        }

        $contestes = $this->dejaContestes($tous);

        return $tous->reject(fn (Mouvement $m) => isset($contestes[$m->entite->value.'-'.$m->id]))
            ->sortByDesc('effectue_le')->take($limite)->values();
    }

    /**
     * Ce qui a été buqué, en clair (« 2 × Pinte, 1 × Chips »), pour chaque
     * conso qui a un détail : le PG doit savoir de quoi on parle avant de
     * contester. Une lecture par entité (le compte 2 a sa propre base).
     *
     * @param  Collection<int, Mouvement>  $mouvements
     * @return array<string, string> par « entité-mouvement »
     */
    public function details(Collection $mouvements): array
    {
        $details = [];
        foreach ($mouvements->groupBy(fn (Mouvement $m) => $m->entite->value) as $entite => $groupe) {
            $lignes = BuquageLigne::de(Entite::from($entite))->whereIn('mouvement_id', $groupe->pluck('id'))->orderBy('id')->get();
            foreach ($lignes->groupBy('mouvement_id') as $mouvementId => $duMouvement) {
                $details[$entite.'-'.$mouvementId] = $duMouvement->map(fn ($l) => $l->quantite.' × '.$l->libelle)->join(', ');
            }
        }

        return $details;
    }

    /**
     * Les buquages de harpag's faits pour un service, non annulés, récents.
     *
     * @return Collection<int, Mouvement>
     */
    public function buquagesDuService(Pians $service, int $limite = 100): Collection
    {
        $jours = (int) Reglages::valeur('contestations.delai_jours');

        // Pas de with() : pour le compte 2 le journal est dans une autre base que `pg`.
        $mouvements = Mouvement::de($service->entite)
            ->where('type', TypeMouvement::BuquageService->value)->where('pians_id', $service->id)
            ->where('effectue_le', '>=', now()->subDays($jours))
            ->whereNotExists(fn ($q) => $q->from('mouvements as a')->whereColumn('a.annule_mouvement_id', 'mouvements.id'))
            ->orderByDesc('id')->limit($limite)->get();

        $contestes = $this->dejaContestes($mouvements);
        $pgs = Pg::whereIn('id', $mouvements->pluck('pg_id')->concat($mouvements->pluck('operateur_pg_id'))->filter()->unique())->get()->keyBy('id');

        // setRelation même à null : sinon la vue relancerait le chargement dans la base du journal.
        return $mouvements->each(function (Mouvement $m) use ($contestes, $pgs) {
            $m->setRelation('pg', $pgs->get($m->pg_id));
            $m->setRelation('operateur', $pgs->get($m->operateur_pg_id));
            $m->setAttribute('deja_conteste', isset($contestes[$m->entite->value.'-'.$m->id]));
        });
    }

    /**
     * Parmi ces mouvements, ceux qui ont une contestation en cours ou traitée
     * (une contestation retirée libère sa `cle_unique`).
     *
     * @param  Collection<int, Mouvement>  $mouvements
     * @return Collection<string, int> clés « entite-mouvement »
     */
    private function dejaContestes(Collection $mouvements): Collection
    {
        $cles = $mouvements->map(fn (Mouvement $m) => $m->entite->value.'-'.$m->id)->all();

        return Contestation::whereIn('cle_unique', $cles)->pluck('cle_unique')->flip();
    }

    // --- Prévenir -------------------------------------------------------------------------------------------------------------

    /** @return Collection<int, Pg> ceux qui répondent aux contestations de l'entité */
    public function tresoriers(Entite $entite): Collection
    {
        return MembreRole::with('role', 'niveau', 'pg')->get()
            ->filter(fn (MembreRole $m) => in_array(Permission::Tresorerie->value, $m->niveau->permissions, true)
                && ($m->role->entite === null || $m->role->entite === $entite))
            ->map(fn (MembreRole $m) => $m->pg)->filter()->unique('id')->values();
    }

    /** @return Collection<int, Pg> ceux qui ont la permission de contester pour ce service */
    public function zidentsDuService(Pians $service): Collection
    {
        return MembreRole::with('role', 'niveau', 'pg')->whereHas('role', fn ($q) => $q->where('pians_id', $service->id))->get()
            ->filter(fn (MembreRole $m) => in_array(Permission::ContesterPourLeService->value, $m->niveau->permissions, true))
            ->map(fn (MembreRole $m) => $m->pg)->filter()->unique('id')->values();
    }

    /** Des harpag's ont buqué pour ce service : ses zidents sont prévenus (§ 4.1). Sans effet sur le buquage si l'envoi échoue. */
    public function prevenirLesZidents(Pians $service, int $nombre, int $totalCentimes, string $description): void
    {
        $this->prevenir($this->zidentsDuService($service), new BuquageDeHarpagsNotification($service->nom, $nombre, $totalCentimes, mb_substr($description, 0, 120)));
    }

    /** @param  Collection<int, ?Pg>  $destinataires */
    private function prevenir(Collection $destinataires, \Illuminate\Notifications\Notification $notification): void
    {
        $joignables = $destinataires->filter(fn (?Pg $pg) => $pg && $pg->etat !== EtatCompte::Archive && ! $pg->anonymise_le)->values();
        if ($joignables->isEmpty()) {
            return;
        }

        try {
            Notification::send($joignables, $notification);
        } catch (Throwable $e) {
            // Un mail qui ne part pas ne doit jamais empêcher un buquage ni une réponse.
            Log::warning('Notification de contestation non envoyée : '.$e->getMessage());
        }
    }
}
