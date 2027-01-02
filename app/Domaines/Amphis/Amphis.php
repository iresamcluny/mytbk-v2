<?php

namespace App\Domaines\Amphis;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Ciblage\Ciblage;
use App\Domaines\Ciblage\CibleRefusee;
use App\Domaines\Historique\Historique;
use App\Domaines\Notifications\Avis;
use App\Domaines\Notifications\EnvoyerAvis;
use App\Domaines\Notifications\TypeNotification;
use App\Domaines\Reglages\Reglages;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Réservation d'amphi (§ 5 quinquies) : les amphis, les plages que le
 * gestionnaire ouvre, et les créneaux que les PG y réservent.
 *
 * Règles (toutes les durées sont des réglages « amphis.* ») :
 * - rien n'est réservable en dehors d'une plage ouverte ;
 * - une plage s'adresse à tous les PG ou à des cibles (voir Ciblage) : les
 *   autres ne la voient pas et ne la réservent pas ;
 * - un créneau dure de duree_min à duree_max minutes, par pas de pas_minutes,
 *   compté depuis le début de la plage ;
 * - rien ne se chevauche : un créneau pris n'est plus proposé ;
 * - chaque PG a creneaux_par_personne créneaux au plus par plage ;
 * - le PG peut annuler jusqu'au début de la plage ; le gestionnaire peut
 *   confirmer, déplacer, annuler (avec une raison) et rétablir.
 *
 * Les droits sont vérifiés ici (DroitsAmphis), jamais seulement dans l'écran.
 * Tous les instants sont en UTC ; l'heure de l'école se règle dans Horloge.
 */
class Amphis
{
    public function __construct(private DroitsAmphis $droits, private DepotsPdf $pdf) {}

    // --- Réglages ------------------------------------------------------------------------

    public function pas(): int
    {
        return (int) Reglages::valeur('amphis.pas_minutes');
    }

    public function dureeMin(): int
    {
        return (int) Reglages::valeur('amphis.duree_min_minutes');
    }

    public function dureeMax(): int
    {
        return (int) Reglages::valeur('amphis.duree_max_minutes');
    }

    // --- Les amphis ---------------------------------------------------------------------

    /**
     * Crée un amphi. Un gestionnaire le crée pour l'un de ses rôles ; un admin
     * iresam choisit le rôle (ou aucun).
     *
     * @throws AmphiRefuse
     */
    public function creerAmphi(Pg $auteur, string $nom, ?string $lieu, ?int $roleId): Amphi
    {
        if (! $this->droits->estGestionnaire($auteur)) {
            throw new AmphiRefuse('Tu n’as pas le droit de gérer les amphis.');
        }
        $this->verifierRole($auteur, $roleId);

        $nom = $this->nomValide($nom);
        $lieu = $this->texteOuNull($lieu, 120, 'Le lieu');

        $amphi = Amphi::create(['nom' => $nom, 'lieu' => $lieu, 'role_id' => $roleId, 'actif' => true]);
        Historique::noter('amphi.cree', $amphi, ['nom' => $nom, 'role_id' => $roleId], $auteur->id);

        return $amphi;
    }

    /** @throws AmphiRefuse */
    public function modifierAmphi(Pg $auteur, Amphi $amphi, string $nom, ?string $lieu, ?int $roleId): Amphi
    {
        $this->exigerGestion($auteur, $amphi);
        if ($roleId !== $amphi->role_id) {
            $this->verifierRole($auteur, $roleId);
        }

        $nom = $this->nomValide($nom, $amphi);
        $amphi->update(['nom' => $nom, 'lieu' => $this->texteOuNull($lieu, 120, 'Le lieu'), 'role_id' => $roleId]);
        Historique::noter('amphi.modifie', $amphi, ['nom' => $nom, 'role_id' => $roleId], $auteur->id);

        return $amphi;
    }

    /** Archiver un amphi (ou le remettre en service) : plus de plage ni de réservation, rien n'est effacé. */
    public function archiver(Pg $auteur, Amphi $amphi, bool $archive): void
    {
        $this->exigerGestion($auteur, $amphi);
        $amphi->update(['actif' => ! $archive]);
        Historique::noter($archive ? 'amphi.archive' : 'amphi.remis_en_service', $amphi, [], $auteur->id);
    }

    // --- Les plages ---------------------------------------------------------------------

    /** @throws AmphiRefuse */
    public function ouvrirPlage(Pg $auteur, Amphi $amphi, CarbonInterface $debut, CarbonInterface $fin, ?string $titre = null, bool $tous = true, array $cibles = []): PlageAmphi
    {
        $this->exigerGestion($auteur, $amphi);
        if (! $amphi->actif) {
            throw new AmphiRefuse('Cet amphi est archivé : remets-le en service pour y ouvrir une plage.');
        }
        if ($fin->lte($debut)) {
            throw new AmphiRefuse('La plage doit finir après son début.');
        }
        if ($fin->lte(now())) {
            throw new AmphiRefuse('Cette plage est déjà passée.');
        }
        if ($this->minutesEntre($debut, $fin) < $this->dureeMin()) {
            throw new AmphiRefuse('La plage est plus courte qu’un créneau (minimum '.$this->dureeMin().' minutes).');
        }
        $titre = $this->texteOuNull($titre, 120, 'Le titre');
        $cibles = $this->ciblesValides($tous, $cibles);

        return DB::transaction(function () use ($auteur, $amphi, $debut, $fin, $titre, $tous, $cibles) {
            // Deux gestionnaires qui ouvrent en même temps : le second attend le premier.
            Amphi::query()->lockForUpdate()->findOrFail($amphi->id);
            $this->verifierPlageLibre($amphi, $debut, $fin, null);

            $plage = PlageAmphi::create([
                'amphi_id' => $amphi->id, 'titre' => $titre, 'debut' => $debut, 'fin' => $fin, 'creee_par_pg_id' => $auteur->id,
                'tous_les_pg' => $tous,
            ]);
            foreach ($cibles as $cible) {
                $plage->cibles()->create($cible);
            }
            Historique::noter('amphi.plage_ouverte', $plage, ['amphi' => $amphi->nom, 'debut' => $debut->toIso8601String(), 'fin' => $fin->toIso8601String()], $auteur->id);

            return $plage;
        });
    }

    /**
     * Change une plage ouverte : l'amphi (donc le lieu), le jour, les heures,
     * le titre. Quand le début bouge, les créneaux réservés suivent (même
     * écart avec le début) ; sans $suivre, ils gardent leurs heures et doivent
     * tenir dans la nouvelle plage. Les personnes dont le lieu ou l'heure
     * change sont prévenues. Rien n'est annulé : si un créneau ne tient pas,
     * tout est refusé.
     *
     * @return int le nombre de réservations dont la personne est prévenue
     *
     * @throws AmphiRefuse
     */
    public function modifierPlage(Pg $auteur, PlageAmphi $plage, Amphi $amphi, CarbonInterface $debut, CarbonInterface $fin, ?string $titre = null, bool $suivre = true, ?string $motif = null): int
    {
        $this->exigerGestion($auteur, $plage->amphi);
        $this->exigerGestion($auteur, $amphi);
        $titre = $this->texteOuNull($titre, 120, 'Le titre');
        $motif = $this->texteOuNull($motif, 300, 'La raison');

        [$aPrevenir, $ancienAmphi] = DB::transaction(function () use ($auteur, $plage, $amphi, $debut, $fin, $titre, $suivre, $motif) {
            Amphi::query()->whereKey([$plage->amphi_id, $amphi->id])->orderBy('id')->lockForUpdate()->get();
            // Les réservations en cours attendent : elles verrouillent aussi la plage.
            $actuelle = PlageAmphi::query()->lockForUpdate()->with('amphi')->findOrFail($plage->id);

            if ($actuelle->estAnnulee()) {
                throw new AmphiRefuse('Cette plage est annulée : rouvre-la avant de la modifier.');
            }
            if ($actuelle->estTerminee()) {
                throw new AmphiRefuse('Cette plage est terminée.');
            }
            $changeDAmphi = $amphi->id !== $actuelle->amphi_id;
            if ($changeDAmphi && ! $amphi->actif) {
                throw new AmphiRefuse('Cet amphi est archivé : remets-le en service pour y mettre la plage.');
            }
            if ($fin->lte($debut)) {
                throw new AmphiRefuse('La plage doit finir après son début.');
            }
            if ($fin->lte(now())) {
                throw new AmphiRefuse('La plage ne peut pas finir dans le passé.');
            }
            if ($this->minutesEntre($debut, $fin) < $this->dureeMin()) {
                throw new AmphiRefuse('La plage est plus courte qu’un créneau (minimum '.$this->dureeMin().' minutes).');
            }
            $this->verifierPlageLibre($amphi, $debut, $fin, $actuelle->id);

            $ecart = $debut->getTimestamp() - $actuelle->debut->getTimestamp();
            $bouge = $ecart !== 0 || $fin->getTimestamp() !== $actuelle->fin->getTimestamp();
            $aPrevenir = $this->replacerLesReservations($auteur, $actuelle, $debut, $fin, $suivre ? $ecart : 0, $changeDAmphi);

            $avant = ['amphi' => $actuelle->amphi->nom, 'debut' => $actuelle->debut->toIso8601String(), 'fin' => $actuelle->fin->toIso8601String()];
            $ancienAmphi = $actuelle->amphi;
            $actuelle->update([
                'amphi_id' => $amphi->id, 'titre' => $titre, 'debut' => $debut, 'fin' => $fin,
                // Autre lieu ou autre moment : on peut à nouveau prévenir le public de la plage.
                'prevenus_le' => $changeDAmphi || $bouge ? null : $actuelle->prevenus_le,
            ]);
            Historique::noter('amphi.plage_modifiee', $actuelle, [
                'avant' => $avant,
                'apres' => ['amphi' => $amphi->nom, 'debut' => $debut->toIso8601String(), 'fin' => $fin->toIso8601String()],
                'motif' => $motif,
            ], $auteur->id);

            return [$aPrevenir, $ancienAmphi];
        });

        $plage->refresh()->setRelation('amphi', $amphi);

        $lieu = $amphi->nom.($amphi->lieu ? ' ('.$amphi->lieu.')' : '');
        foreach ($aPrevenir as $r) {
            $this->prevenir($r->pg, 'ta réservation d’amphi change', 'Ta réservation a maintenant lieu le '.$this->quand($r).', '.$lieu
                .($ancienAmphi->id !== $amphi->id ? ' au lieu de '.$ancienAmphi->nom : '').'.'.($motif ? ' Raison : '.$motif : ''));
        }

        return $aPrevenir->count();
    }

    /**
     * Pour modifierPlage : vérifie que chaque créneau pris tient dans la
     * nouvelle plage, décale les réservations de $ecart secondes (les annulées
     * aussi, pour qu'elles restent rétablissables) et rend celles dont la
     * personne doit être prévenue.
     *
     * @return Collection<int, ReservationAmphi>
     *
     * @throws AmphiRefuse
     */
    private function replacerLesReservations(Pg $auteur, PlageAmphi $plage, CarbonInterface $debut, CarbonInterface $fin, int $ecart, bool $changeDAmphi): Collection
    {
        $toutes = $plage->reservations()->with('pg')->get();
        $prises = $toutes->filter(fn (ReservationAmphi $r) => $r->statut->occupe())->values();
        $maintenant = now()->getTimestamp() - (now()->getTimestamp() % 60);
        $debutBouge = $debut->getTimestamp() !== $plage->debut->getTimestamp();

        $dehors = 0;
        foreach ($prises as $r) {
            $d = $r->debut->getTimestamp() + $ecart;
            $f = $r->fin->getTimestamp() + $ecart;
            if ($d < $debut->getTimestamp() || $f > $fin->getTimestamp()) {
                $dehors++;

                continue;
            }
            if ($ecart !== 0 && $d < $maintenant) {
                throw new AmphiRefuse('Un créneau réservé tomberait dans le passé : choisis une heure plus tardive.');
            }
            // Les créneaux se comptent par pas depuis le début de la plage.
            if ($ecart === 0 && $debutBouge && intdiv($d - $debut->getTimestamp(), 60) % $this->pas() !== 0) {
                throw new AmphiRefuse('Change le début par pas de '.$this->pas().' minutes, pour que les créneaux réservés restent alignés.');
            }
        }
        if ($dehors > 0) {
            throw new AmphiRefuse($dehors.' créneau(x) réservé(s) ne tiennent pas dans ces heures : élargis la plage, ou déplace-les d’abord.');
        }

        if ($ecart !== 0) {
            foreach ($toutes as $r) {
                $r->update([
                    'debut' => $r->debut->copy()->addSeconds($ecart), 'fin' => $r->fin->copy()->addSeconds($ecart),
                    'modifiee_par_pg_id' => $auteur->id,
                ]);
            }
        }

        return $ecart !== 0 || $changeDAmphi ? $prises : $prises->take(0);
    }

    // --- Qui est visé -------------------------------------------------------------------

    /** Change le public d'une plage. Les réservations déjà faites restent. */
    public function cibler(Pg $auteur, PlageAmphi $plage, bool $tous, array $cibles): void
    {
        $this->exigerGestion($auteur, $plage->amphi);
        $cibles = $this->ciblesValides($tous, $cibles);

        DB::transaction(function () use ($auteur, $plage, $tous, $cibles) {
            $plage->update(['tous_les_pg' => $tous]);
            $plage->cibles()->delete();
            foreach ($cibles as $cible) {
                $plage->cibles()->create($cible);
            }
            $plage->unsetRelation('cibles');
            Historique::noter('amphi.plage_ciblee', $plage, ['public' => app(Ciblage::class)->decrire($tous, $plage->cibles)], $auteur->id);
        });
    }

    /** Ce PG fait-il partie du public de la plage ? */
    public function estVise(PlageAmphi $plage, Pg $pg): bool
    {
        return $plage->tous_les_pg || app(Ciblage::class)->vise($pg, $plage->cibles);
    }

    /** Il la voit s'il est visé, s'il gère l'amphi, ou s'il y a déjà une réservation. */
    public function peutVoirPlage(PlageAmphi $plage, Pg $pg): bool
    {
        return $this->estVise($plage, $pg)
            || $this->droits->peutGerer($pg, $plage->amphi)
            || $plage->reservations()->where('pg_id', $pg->id)->exists();
    }

    /**
     * Envoie aux PG visés « des créneaux sont ouverts », une seule fois par plage.
     *
     * @return int le nombre de PG prévenus
     *
     * @throws AmphiRefuse
     */
    public function prevenirLesVises(Pg $auteur, PlageAmphi $plage): int
    {
        $this->exigerGestion($auteur, $plage->amphi);
        if ($plage->estAnnulee() || $plage->estTerminee()) {
            throw new AmphiRefuse('Cette plage est annulée ou terminée : personne à prévenir.');
        }
        // La date est posée d'abord, en une requête : un double clic ne prévient pas deux fois.
        if (! PlageAmphi::query()->whereKey($plage->id)->whereNull('prevenus_le')->update(['prevenus_le' => now()])) {
            throw new AmphiRefuse('Les PG de cette plage ont déjà été prévenus.');
        }

        $avis = new Avis(
            TypeNotification::Amphi,
            'Créneaux d’amphi ouverts',
            $plage->amphi->nom.', '.Horloge::jour($plage->debut).' de '.Horloge::heure($plage->debut).' à '.Horloge::heure($plage->fin).($plage->titre ? ' : '.$plage->titre : '').'.',
            route('amphis'),
        );
        $vises = app(Ciblage::class)->pgVises($plage->tous_les_pg, $plage->cibles()->get());
        $nombre = (clone $vises)->count();
        EnvoyerAvis::aTous($vises, $avis);
        $plage->refresh();
        Historique::noter('amphi.pg_prevenus', $plage, ['nombre' => $nombre], $auteur->id);

        return $nombre;
    }

    /** @return list<array{type: string, valeur: string}> */
    private function ciblesValides(bool $tous, array $cibles): array
    {
        if ($tous) {
            return [];
        }
        try {
            $cibles = app(Ciblage::class)->valides($cibles);
        } catch (CibleRefusee $e) {
            throw new AmphiRefuse($e->getMessage());
        }
        if ($cibles === []) {
            throw new AmphiRefuse('Choisis au moins une promo, une responsabilité, un rôle ou un groupe, ou « tout le monde ».');
        }

        return $cibles;
    }

    /**
     * Annule la plage : toutes ses réservations sont annulées avec la même
     * raison et les PG sont prévenus. Se défait par rouvrirPlage (les
     * réservations se rétablissent une à une).
     *
     * @throws AmphiRefuse
     */
    public function annulerPlage(Pg $auteur, PlageAmphi $plage, string $motif): int
    {
        $this->exigerGestion($auteur, $plage->amphi);
        $motif = $this->motifObligatoire($motif);
        if ($plage->estAnnulee()) {
            throw new AmphiRefuse('Cette plage est déjà annulée.');
        }
        if ($plage->estTerminee()) {
            throw new AmphiRefuse('Cette plage est terminée.');
        }

        $concernees = DB::transaction(function () use ($auteur, $plage, $motif) {
            $plage->update(['annulee_le' => now(), 'annulee_motif' => $motif]);
            $reservations = $plage->reservations()->whereIn('statut', StatutReservation::occupantes())->with('pg')->get();
            foreach ($reservations as $r) {
                $r->update(['statut' => StatutReservation::Annulee, 'motif' => $motif, 'modifiee_par_pg_id' => $auteur->id]);
            }
            Historique::noter('amphi.plage_annulee', $plage, ['motif' => $motif, 'reservations' => $reservations->count()], $auteur->id);

            return $reservations;
        });

        foreach ($concernees as $r) {
            $this->prevenir($r->pg, 'ta réservation d’amphi est annulée', 'Ta réservation du '.$this->quand($r).' est annulée : '.$motif);
        }

        return $concernees->count();
    }

    /** Défait l'annulation d'une plage (tant qu'elle n'est pas terminée et qu'une autre n'a pas pris sa place). */
    public function rouvrirPlage(Pg $auteur, PlageAmphi $plage): void
    {
        $this->exigerGestion($auteur, $plage->amphi);
        if (! $plage->estAnnulee()) {
            return;
        }
        if ($plage->estTerminee()) {
            throw new AmphiRefuse('Cette plage est terminée.');
        }

        DB::transaction(function () use ($auteur, $plage) {
            Amphi::query()->lockForUpdate()->findOrFail($plage->amphi_id);
            $this->verifierPlageLibre($plage->amphi, $plage->debut, $plage->fin, $plage->id);
            $plage->update(['annulee_le' => null, 'annulee_motif' => null]);
            Historique::noter('amphi.plage_rouverte', $plage, [], $auteur->id);
        });
    }

    // --- Lire le calendrier ----------------------------------------------------------------

    /**
     * Les plages d'une semaine (du lundi à l'heure de l'école), des amphis en
     * service, avec leurs réservations qui occupent un créneau.
     *
     * @return Collection<int, PlageAmphi>
     */
    public function plagesDeLaSemaine(CarbonInterface $lundi, ?int $amphiId = null, ?Pg $pour = null): Collection
    {
        $debut = $lundi->copy()->utc();
        $fin = $lundi->copy()->addDays(7)->utc();

        return PlageAmphi::query()
            ->whereNull('annulee_le')
            ->where('debut', '<', $fin)->where('fin', '>', $debut)
            ->whereHas('amphi', fn ($q) => $q->where('actif', true))
            ->when($amphiId, fn ($q) => $q->where('amphi_id', $amphiId))
            ->with(['amphi', 'reservations' => fn ($q) => $q->whereIn('statut', StatutReservation::occupantes())])
            ->orderBy('debut')->get()
            ->filter(fn (PlageAmphi $p) => ! $pour || $this->peutVoirPlage($p, $pour))
            ->values();
    }

    /**
     * Les créneaux encore libres d'une plage, du plus tôt au plus tard : chacun
     * est un trou entre deux réservations, aligné sur le pas, avec la durée
     * maximale qu'on peut y prendre. Rien dans le passé.
     *
     * @return list<array{debut: Carbon, minutes: int}> « minutes » = la durée la plus longue possible depuis ce départ
     */
    public function departsPossibles(PlageAmphi $plage, ?ReservationAmphi $sauf = null): array
    {
        $pas = $this->pas();
        $max = $this->dureeMax();
        $min = $this->dureeMin();

        $prises = $plage->reservations()->whereIn('statut', StatutReservation::occupantes())
            ->when($sauf, fn ($q) => $q->where('id', '!=', $sauf->id))->get();

        $departs = [];
        $fin = $plage->fin->getTimestamp();
        $maintenant = now()->getTimestamp();
        for ($t = $plage->debut->getTimestamp(); $t + $min * 60 <= $fin; $t += $pas * 60) {
            if ($t < $maintenant - ($maintenant % 60)) {
                continue;
            }
            // Jusqu'où est-ce libre depuis ce départ ?
            $limite = $fin;
            $occupe = false;
            foreach ($prises as $r) {
                if ($r->debut->getTimestamp() <= $t && $r->fin->getTimestamp() > $t) {
                    $occupe = true;
                    break;
                }
                if ($r->debut->getTimestamp() > $t) {
                    $limite = min($limite, $r->debut->getTimestamp());
                }
            }
            if ($occupe) {
                continue;
            }
            $libres = intdiv($limite - $t, 60);
            $libres -= $libres % $pas;
            $minutes = min($max, $libres);
            if ($minutes >= $min) {
                $departs[] = ['debut' => Carbon::createFromTimestampUTC($t), 'minutes' => $minutes];
            }
        }

        return $departs;
    }

    /**
     * Les trous libres d'une plage (entre les réservations), pour les montrer
     * dans le calendrier. Ce qui est passé est écarté, le début est aligné sur le pas.
     *
     * @return list<array{debut: Carbon, fin: Carbon}>
     */
    public function trous(PlageAmphi $plage): array
    {
        $pas = $this->pas() * 60;
        $min = $this->dureeMin() * 60;
        $maintenant = now()->getTimestamp() - (now()->getTimestamp() % 60);
        $curseur = $plage->debut->getTimestamp();
        $fin = $plage->fin->getTimestamp();

        $bornes = [];
        foreach ($plage->reservations->filter(fn (ReservationAmphi $r) => $r->statut->occupe())->sortBy('debut') as $r) {
            if ($r->debut->getTimestamp() > $curseur) {
                $bornes[] = [$curseur, $r->debut->getTimestamp()];
            }
            $curseur = max($curseur, $r->fin->getTimestamp());
        }
        if ($fin > $curseur) {
            $bornes[] = [$curseur, $fin];
        }

        $trous = [];
        foreach ($bornes as [$d, $f]) {
            if ($d < $maintenant) {
                $d += (int) ceil(($maintenant - $d) / $pas) * $pas;
            }
            if ($f - $d >= $min) {
                $trous[] = ['debut' => Carbon::createFromTimestampUTC($d), 'fin' => Carbon::createFromTimestampUTC($f)];
            }
        }

        return $trous;
    }

    /** Une plage a-t-elle encore au moins un créneau libre ? */
    public function aDeLaPlace(PlageAmphi $plage): bool
    {
        return $this->departsPossibles($plage) !== [];
    }

    // --- Réserver ---------------------------------------------------------------------------

    /** @throws AmphiRefuse */
    public function reserver(Pg $pg, PlageAmphi $plage, CarbonInterface $debut, int $minutes, string $titre, ?string $description = null): ReservationAmphi
    {
        $titre = $this->titreValide($titre);
        $description = $this->texteOuNull($description, 1000, 'La description');

        return DB::transaction(function () use ($pg, $plage, $debut, $minutes, $titre, $description) {
            // Deux PG sur le même créneau : le second attend le premier, puis voit le créneau pris.
            $plage = PlageAmphi::query()->lockForUpdate()->with('amphi')->findOrFail($plage->id);

            if (! $this->estVise($plage, $pg) && ! $this->droits->peutGerer($pg, $plage->amphi)) {
                throw new AmphiRefuse('Cette plage ne s’adresse pas à toi.');
            }
            $this->verifierCreneau($plage, $debut, $minutes, null);

            $deja = ReservationAmphi::query()->where('plage_id', $plage->id)->where('pg_id', $pg->id)
                ->whereIn('statut', StatutReservation::occupantes())->count();
            $limite = (int) Reglages::valeur('amphis.creneaux_par_personne');
            if ($deja >= $limite) {
                throw new AmphiRefuse($limite === 1
                    ? 'Tu as déjà un créneau dans cette plage. Annule-le d’abord si tu veux en changer.'
                    : "Tu as déjà $limite créneaux dans cette plage, c’est le maximum.");
            }

            $reservation = ReservationAmphi::create([
                'plage_id' => $plage->id, 'pg_id' => $pg->id,
                'debut' => $debut, 'fin' => $debut->copy()->addMinutes($minutes),
                'titre' => $titre, 'description' => $description,
                'statut' => StatutReservation::EnAttente, 'modifiee_par_pg_id' => $pg->id,
            ]);
            Historique::noter('amphi.reservee', $reservation, ['plage' => $plage->id, 'minutes' => $minutes], $pg->id);

            return $reservation;
        });
    }

    /**
     * Change le titre et la description. Le PG le fait jusqu'au début de la
     * plage ; le gestionnaire jusqu'à sa fin.
     *
     * @throws AmphiRefuse
     */
    public function modifier(Pg $pg, ReservationAmphi $reservation, string $titre, ?string $description): void
    {
        $plage = $reservation->plage;
        $gestionnaire = $this->droits->peutGerer($pg, $plage->amphi);
        if (! $reservation->statut->occupe()) {
            throw new AmphiRefuse('Cette réservation est annulée.');
        }
        if ($reservation->pg_id !== $pg->id && ! $gestionnaire) {
            throw new AmphiRefuse('Cette réservation n’est pas la tienne.');
        }
        if ($reservation->pg_id === $pg->id && ! $gestionnaire && $plage->aCommence()) {
            throw new AmphiRefuse('La plage a commencé : on ne change plus la réservation.');
        }
        if ($plage->estTerminee()) {
            throw new AmphiRefuse('Cette plage est terminée.');
        }

        $reservation->update([
            'titre' => $this->titreValide($titre),
            'description' => $this->texteOuNull($description, 1000, 'La description'),
        ]);
        Historique::noter('amphi.modifiee', $reservation, [], $pg->id);
    }

    /**
     * Annule une réservation. Le PG annule la sienne jusqu'au début de la plage
     * (moins amphis.annulation_minutes_avant) et son PDF est effacé aussitôt.
     * Le gestionnaire annule celle d'un autre avec une raison, le PDF est gardé
     * pour pouvoir rétablir, et la personne est prévenue.
     *
     * @throws AmphiRefuse
     */
    public function annuler(Pg $auteur, ReservationAmphi $reservation, ?string $motif = null): void
    {
        $plage = $reservation->plage;
        if (! $reservation->statut->occupe()) {
            return;
        }

        if ($reservation->pg_id === $auteur->id) {
            $limite = $plage->debut->copy()->subMinutes((int) Reglages::valeur('amphis.annulation_minutes_avant'));
            if (now()->gte($limite) && ! $this->droits->peutGerer($auteur, $plage->amphi)) {
                throw new AmphiRefuse('La plage commence bientôt : seul le gestionnaire de l’amphi peut encore annuler. Préviens-le.');
            }
            DB::transaction(function () use ($auteur, $reservation) {
                $this->pdf->effacer($reservation);
                $reservation->update(['statut' => StatutReservation::Annulee, 'motif' => null, 'modifiee_par_pg_id' => $auteur->id]);
                Historique::noter('amphi.annulee_par_le_pg', $reservation, [], $auteur->id);
            });

            return;
        }

        $this->exigerGestion($auteur, $plage->amphi);
        $motif = $this->motifObligatoire($motif);
        $reservation->update(['statut' => StatutReservation::Annulee, 'motif' => $motif, 'modifiee_par_pg_id' => $auteur->id]);
        Historique::noter('amphi.annulee', $reservation, ['motif' => $motif], $auteur->id);
        $this->prevenir($reservation->pg, 'ta réservation d’amphi est annulée', 'Ta réservation du '.$this->quand($reservation).' est annulée : '.$motif);
    }

    // --- Le gestionnaire suit les réservations ------------------------------------------------

    /** @throws AmphiRefuse */
    public function confirmer(Pg $gestionnaire, ReservationAmphi $reservation): void
    {
        $this->exigerGestion($gestionnaire, $reservation->plage->amphi);
        if (! in_array($reservation->statut, [StatutReservation::EnAttente, StatutReservation::Deplacee], true)) {
            throw new AmphiRefuse('Cette réservation n’est pas à confirmer.');
        }

        $reservation->update(['statut' => StatutReservation::Confirmee, 'motif' => null, 'modifiee_par_pg_id' => $gestionnaire->id]);
        Historique::noter('amphi.confirmee', $reservation, [], $gestionnaire->id);
        $this->prevenir($reservation->pg, 'ta réservation d’amphi est confirmée', 'Ta réservation du '.$this->quand($reservation).' est confirmée.');
    }

    /**
     * Déplace une réservation sur un autre créneau libre (de la même plage ou
     * d'une autre plage d'un amphi qu'il gère).
     *
     * @throws AmphiRefuse
     */
    public function deplacer(Pg $gestionnaire, ReservationAmphi $reservation, PlageAmphi $cible, CarbonInterface $debut, int $minutes, ?string $motif = null): void
    {
        $this->exigerGestion($gestionnaire, $reservation->plage->amphi);
        $this->exigerGestion($gestionnaire, $cible->amphi);
        if (! $reservation->statut->occupe()) {
            throw new AmphiRefuse('Cette réservation est annulée : rétablis-la d’abord.');
        }
        $motif = $this->texteOuNull($motif, 300, 'La raison');

        DB::transaction(function () use ($gestionnaire, $reservation, $cible, $debut, $minutes, $motif) {
            $cible = PlageAmphi::query()->lockForUpdate()->with('amphi')->findOrFail($cible->id);
            $this->verifierCreneau($cible, $debut, $minutes, $reservation);

            $ancienne = $this->quand($reservation);
            $reservation->update([
                'plage_id' => $cible->id, 'debut' => $debut, 'fin' => $debut->copy()->addMinutes($minutes),
                'statut' => StatutReservation::Deplacee, 'motif' => $motif, 'modifiee_par_pg_id' => $gestionnaire->id,
            ]);
            Historique::noter('amphi.deplacee', $reservation, ['de' => $ancienne, 'plage' => $cible->id], $gestionnaire->id);
        });

        $reservation->refresh();
        $this->prevenir($reservation->pg, 'ta réservation d’amphi est déplacée', 'Ta réservation est déplacée : elle a maintenant lieu le '.$this->quand($reservation).($motif ? ' ('.$motif.').' : '.'));
    }

    /** Défait une annulation : la réservation revient « en attente » si son créneau est encore libre. */
    public function retablir(Pg $gestionnaire, ReservationAmphi $reservation): void
    {
        $this->exigerGestion($gestionnaire, $reservation->plage->amphi);
        if ($reservation->statut !== StatutReservation::Annulee) {
            return;
        }

        DB::transaction(function () use ($gestionnaire, $reservation) {
            $plage = PlageAmphi::query()->lockForUpdate()->with('amphi')->findOrFail($reservation->plage_id);
            $this->verifierCreneau($plage, $reservation->debut, $reservation->minutes(), $reservation);
            $reservation->update(['statut' => StatutReservation::EnAttente, 'motif' => null, 'modifiee_par_pg_id' => $gestionnaire->id]);
            Historique::noter('amphi.retablie', $reservation, [], $gestionnaire->id);
        });

        $this->prevenir($reservation->pg, 'ta réservation d’amphi est rétablie', 'Ta réservation du '.$this->quand($reservation).' est rétablie (en attente de confirmation).');
    }

    // --- Mes réservations ---------------------------------------------------------------------

    /** @return Collection<int, ReservationAmphi> celles d'un PG qui ne sont pas finies, dans l'ordre */
    public function aVenirDe(Pg $pg): Collection
    {
        return ReservationAmphi::query()->where('pg_id', $pg->id)->with('plage.amphi')
            ->whereHas('plage', fn ($q) => $q->where('fin', '>', now()))
            ->orderBy('debut')->get();
    }

    /** @return Collection<int, ReservationAmphi> les dernières déjà passées */
    public function passeesDe(Pg $pg, int $nombre = 10): Collection
    {
        return ReservationAmphi::query()->where('pg_id', $pg->id)->with('plage.amphi')
            ->whereHas('plage', fn ($q) => $q->where('fin', '<=', now()))
            ->orderByDesc('debut')->limit($nombre)->get();
    }

    /** « lundi 14 décembre à 14:30 » : le moment d'une réservation, pour un message. */
    /** Le créneau qui passe juste avant celui-ci, dans le même amphi et le même jour. */
    public function justeAvant(ReservationAmphi $reservation): ?ReservationAmphi
    {
        $occupes = array_values(array_filter(StatutReservation::cases(), fn (StatutReservation $s) => $s->occupe()));

        return ReservationAmphi::query()
            ->whereIn('statut', array_map(fn (StatutReservation $s) => $s->value, $occupes))
            ->whereHas('plage', fn ($q) => $q->where('amphi_id', $reservation->plage->amphi_id)->whereNull('annulee_le'))
            ->where('fin', '<=', $reservation->debut)
            ->where('debut', '>=', Horloge::debutDuJour(Horloge::local($reservation->debut)->format('Y-m-d')))
            ->orderByDesc('fin')
            ->first();
    }

    public function quand(ReservationAmphi $reservation): string
    {
        return Horloge::jour($reservation->debut).' à '.Horloge::heure($reservation->debut);
    }

    // --- Vérifications internes ------------------------------------------------------------

    /** @throws AmphiRefuse */
    private function verifierCreneau(PlageAmphi $plage, CarbonInterface $debut, int $minutes, ?ReservationAmphi $sauf): void
    {
        $pas = $this->pas();
        $fin = $debut->copy()->addMinutes($minutes);

        if ($plage->estAnnulee()) {
            throw new AmphiRefuse('Cette plage est annulée.');
        }
        if (! $plage->amphi->actif) {
            throw new AmphiRefuse('Cet amphi est archivé.');
        }
        if ($minutes < $this->dureeMin() || $minutes > $this->dureeMax() || $minutes % $pas !== 0) {
            throw new AmphiRefuse('Un créneau dure de '.$this->dureeMin().' à '.$this->dureeMax().' minutes, par pas de '.$pas.' minutes.');
        }
        if ($debut->lt($plage->debut) || $fin->gt($plage->fin) || intdiv($debut->getTimestamp() - $plage->debut->getTimestamp(), 60) % $pas !== 0) {
            throw new AmphiRefuse('Ce créneau est en dehors de la plage ouverte.');
        }
        if ($debut->getTimestamp() < now()->getTimestamp() - (now()->getTimestamp() % 60)) {
            throw new AmphiRefuse('Ce créneau a déjà commencé.');
        }

        $pris = ReservationAmphi::query()->where('plage_id', $plage->id)->whereIn('statut', StatutReservation::occupantes())
            ->when($sauf, fn ($q) => $q->where('id', '!=', $sauf->id))
            ->where('debut', '<', $fin)->where('fin', '>', $debut)->exists();
        if ($pris) {
            throw new AmphiRefuse('Ce créneau n’est plus libre. Choisis-en un autre.');
        }
    }

    /** @throws AmphiRefuse */
    private function verifierPlageLibre(Amphi $amphi, CarbonInterface $debut, CarbonInterface $fin, ?int $sauf): void
    {
        $existe = PlageAmphi::query()->where('amphi_id', $amphi->id)->whereNull('annulee_le')
            ->when($sauf, fn ($q) => $q->where('id', '!=', $sauf))
            ->where('debut', '<', $fin)->where('fin', '>', $debut)->exists();
        if ($existe) {
            throw new AmphiRefuse('Une autre plage de cet amphi couvre déjà une partie de ces heures.');
        }
    }

    private function exigerGestion(Pg $pg, Amphi $amphi): void
    {
        if (! $this->droits->peutGerer($pg, $amphi)) {
            throw new AmphiRefuse('Tu ne gères pas cet amphi.');
        }
    }

    /** Un gestionnaire ne choisit que parmi ses rôles ; un admin choisit n'importe quel rôle ou aucun. */
    private function verifierRole(Pg $auteur, ?int $roleId): void
    {
        if ($auteur->estAdminIresam()) {
            return;
        }
        if ($roleId === null || ! $this->droits->rolesGestionnaires($auteur)->contains('id', $roleId)) {
            throw new AmphiRefuse('Choisis un de tes rôles de gestionnaire d’amphi.');
        }
    }

    private function nomValide(string $nom, ?Amphi $sauf = null): string
    {
        $nom = trim($nom);
        if (mb_strlen($nom) < 2 || mb_strlen($nom) > 80) {
            throw new AmphiRefuse('Le nom de l’amphi doit faire de 2 à 80 caractères.');
        }
        if (Amphi::query()->where('nom', $nom)->when($sauf, fn ($q) => $q->where('id', '!=', $sauf->id))->exists()) {
            throw new AmphiRefuse('Un amphi porte déjà ce nom.');
        }

        return $nom;
    }

    private function titreValide(string $titre): string
    {
        $titre = trim($titre);
        if (mb_strlen($titre) < 2 || mb_strlen($titre) > 120) {
            throw new AmphiRefuse('Le titre doit faire de 2 à 120 caractères : c’est ce que les autres verront dans le calendrier.');
        }

        return $titre;
    }

    private function motifObligatoire(?string $motif): string
    {
        $motif = trim((string) $motif);
        if ($motif === '') {
            throw new AmphiRefuse('Dis pourquoi : la personne lira cette raison.');
        }
        if (mb_strlen($motif) > 300) {
            throw new AmphiRefuse('La raison est trop longue (300 caractères au plus).');
        }

        return $motif;
    }

    private function texteOuNull(?string $texte, int $max, string $quoi): ?string
    {
        $texte = trim((string) $texte);
        if ($texte === '') {
            return null;
        }
        if (mb_strlen($texte) > $max) {
            throw new AmphiRefuse("$quoi est trop long ($max caractères au plus).");
        }

        return $texte;
    }

    private function minutesEntre(CarbonInterface $a, CarbonInterface $b): int
    {
        return intdiv($b->getTimestamp() - $a->getTimestamp(), 60);
    }

    /** Un avis au PG (dans le site, et par mail s'il l'a demandé) ; s'il ne part pas, la réservation est quand même changée. */
    private function prevenir(?Pg $pg, string $objet, string $phrase): void
    {
        if (! $pg || $pg->etat === EtatCompte::Archive || $pg->anonymise_le) {
            return;
        }

        try {
            Notification::send($pg, new ReservationNotification($objet, $phrase));
        } catch (Throwable $e) {
            Log::warning('Notification d’amphi non envoyée : '.$e->getMessage());
        }
    }
}
