<?php

namespace App\Domaines\Argent;

use App\Domaines\Annuaire\BlocageNegatss;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Exceptions\OperationRefusee;
use App\Domaines\Boutique\BoutiqueCommande;
use App\Domaines\Boutique\StatutBoutique;
use App\Domaines\Caisse\BuquageRefuse;
use App\Domaines\Caisse\Buqueur;
use App\Domaines\Commandes\Commande;
use App\Domaines\Droits\Permission;
use App\Domaines\Historique\Historique;
use App\Domaines\Pians\Pians;
use App\Domaines\Stock\Stock;
use Illuminate\Support\Collection;

/**
 * L'historique d'un compte d'entité (d'un PG, d'un bar, ou tout), et
 * l'annulation de n'importe quelle ligne par son trésorier.
 *
 * L'annulation passe par le domaine qui a fait la ligne quand il a ses propres
 * règles (caisse, rechargement, buquage libre), pour que le stock et
 * l'historique suivent. Toujours en contre-écriture (Journal::annuler).
 */
class AnnulationsDuTresorier
{
    public const MOTIF_MAX = 100;

    public function __construct(
        private Journal $journal,
        private Buqueur $buqueur,
        private Rechargements $rechargements,
        private BuquagesLibres $libres,
        private Stock $stock,
        private BlocageNegatss $blocage,
    ) {}

    /**
     * Les mouvements les plus récents d'abord, avec les noms et ce qui empêche
     * éventuellement de les annuler.
     *
     * @return Collection<int, array{mouvement: Mouvement, pg: ?Pg, auteur: ?Pg, bar: ?Pians, annule: bool, empechement: ?string}>
     */
    public function historique(Entite $entite, ?int $pgId = null, ?int $piansId = null, int $limite = 50): Collection
    {
        $mouvements = Mouvement::de($entite)
            ->when($pgId !== null, fn ($q) => $q->where('pg_id', $pgId))
            ->when($piansId !== null, fn ($q) => $q->where('pians_id', $piansId))
            ->orderByDesc('id')
            ->limit($limite)
            ->get();

        $annules = Mouvement::de($entite)->whereIn('annule_mouvement_id', $mouvements->pluck('id'))->pluck('annule_mouvement_id')->flip();
        $pgs = Pg::whereIn('id', $mouvements->pluck('pg_id')->merge($mouvements->pluck('operateur_pg_id'))->filter()->unique())->get()->keyBy('id');
        $bars = Pians::whereIn('id', $mouvements->pluck('pians_id')->filter()->unique())->get()->keyBy('id');

        $enCours = $this->commandesEnCours($entite, $mouvements->where('type', TypeMouvement::Conso)->pluck('id'));

        return $mouvements->map(fn (Mouvement $m) => [
            'mouvement' => $m,
            'pg' => $pgs->get($m->pg_id),
            'auteur' => $pgs->get($m->operateur_pg_id),
            'bar' => $bars->get($m->pians_id),
            'annule' => $annules->has($m->id),
            'empechement' => $annules->has($m->id) ? 'Déjà annulé.' : $this->empechement($m, $enCours->has($m->id)),
        ]);
    }

    /** Pourquoi cette ligne ne s'annule pas depuis l'historique (null = elle s'annule). */
    private function empechement(Mouvement $m, bool $commandeEnCours): ?string
    {
        return match (true) {
            $m->type === TypeMouvement::Annulation => 'Une annulation ne s’annule pas.',
            $m->type === TypeMouvement::ReportANouveau => 'Solde repris de l’ancien Buqueur : corrige avec un buquage libre.',
            $m->type === TypeMouvement::Envoi => 'S’annule dans « Envois entre PG ».',
            $m->type === TypeMouvement::RechargeCb && $m->canal === Canal::Prestataire => 'Rechargement en ligne : l’argent est chez HelloAsso.',
            $m->type === TypeMouvement::Conso && $commandeEnCours => 'Commande pas encore retirée : annule la commande elle-même.',
            default => null,
        };
    }

    /** Le buquage d'une commande (burger, e-boutique) encore en cours : on annule la commande, pas le buquage. */
    public function commandeEnCours(Mouvement $m): bool
    {
        return $this->commandesEnCours($m->entite, collect([$m->id]))->has($m->id);
    }

    /**
     * Parmi ces mouvements, ceux d'une commande (burger, e-boutique) encore en cours :
     * elle suit son propre écran, qui la rembourse.
     *
     * @param  Collection<int, int>  $mouvementIds
     * @return Collection<int, int> les numéros de mouvement, en clés
     */
    private function commandesEnCours(Entite $entite, Collection $mouvementIds): Collection
    {
        return Commande::query()->where('entite', $entite->value)->whereIn('mouvement_id', $mouvementIds)->enCours()->pluck('mouvement_id')
            ->merge(BoutiqueCommande::query()->where('entite', $entite->value)->whereIn('mouvement_id', $mouvementIds)
                ->whereIn('statut', array_map(fn (StatutBoutique $s) => $s->value, StatutBoutique::enCours()))->pluck('mouvement_id'))
            ->flip();
    }

    /** Un achat du micromarché annulé par le trésorier revient en stock (la caisse le fait déjà pour les siens). */
    public function rendreLeStock(Mouvement $m): void
    {
        if ($m->type === TypeMouvement::Conso && $m->canal === Canal::Micromarche) {
            $this->stock->remettreVente($m);
        }
    }

    /** @throws OperationRefusee */
    public function annuler(Pg $auteur, Mouvement $m, string $motif): Mouvement
    {
        if (! $auteur->aLaPermission(Permission::Tresorerie, entite: $m->entite)) {
            throw new OperationRefusee('Seul le trésorier du compte '.$m->entite->libelle().' annule ici.');
        }
        if ($m->pg_id === $auteur->id) {
            throw new OperationRefusee('Pas sur ton propre compte : demande à un autre trésorier.');
        }
        $motif = trim($motif);
        if ($motif === '' || mb_strlen($motif) > self::MOTIF_MAX) {
            throw new OperationRefusee('Dis pourquoi tu annules ('.self::MOTIF_MAX.' caractères au plus).');
        }
        if ($empechement = $this->empechement($m, $this->commandeEnCours($m))) {
            throw new OperationRefusee($empechement);
        }

        if (MoyenDeRechargement::depuisMouvement($m) !== null) {
            return $this->rechargements->annuler($auteur, $m, $motif);
        }
        if ($m->type === TypeMouvement::BuquageLibre) {
            return $this->libres->annuler($auteur, $m, $motif);
        }
        if ($m->type === TypeMouvement::Conso && $m->canal === Canal::Caisse) {
            try {
                return $this->buqueur->annuler($m, $auteur, $motif);
            } catch (BuquageRefuse $e) {
                throw new OperationRefusee($e->getMessage(), 0, $e);
            }
        }

        $annulation = $this->journal->annuler($m, Canal::Tresorerie, $auteur->id, $motif);
        $this->rendreLeStock($m);

        $pg = Pg::find($m->pg_id);
        Historique::noter('argent.annulation_tresorier', $pg, [
            'entite' => $m->entite->libelle(),
            'mouvement' => $m->id,
            'centimes' => $m->montant_centimes,
            'motif' => $motif,
        ], $auteur->id);

        if ($pg && $annulation->montant_centimes > 0) {
            $this->blocage->leverPour($pg);
        }

        return $annulation;
    }
}
