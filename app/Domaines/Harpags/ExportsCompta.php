<?php

namespace App\Domaines\Harpags;

use App\Domaines\Amphis\Horloge;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Pians\Pians;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Ce dont un harpag's a besoin pour sa compta (§ 3.5 et 4) : tout ce que les
 * harpag's ont buqué dans son entité, sur une période, pour un service ou
 * pour tous :
 *
 * - le **détail des mouvements** (qui, quoi, combien, pour quel service, quel
 *   lot, quelle annulation) ;
 * - le **bilan par service** : total buqué, annulations, net.
 *
 * Lecture seule. Ce sont les mouvements du canal « harpag's » : buquages pour
 * un service, listes validées, imports, et leurs annulations. Les chiffres du
 * bilan sont toujours égaux à la somme des lignes du détail.
 *
 * Les rechargements (liquide, chèque, virement, CB des harpag's, HelloAsso)
 * s'exportent à part (source « rechargements »), avec un bilan par moyen :
 * ce sont des entrées d'argent, pas des ventes.
 *
 * Les buquages libres des trésoriers aussi (source « libres »), avec un bilan
 * débits / crédits : ils peuvent aller dans les deux sens et n'ont pas de service.
 */
class ExportsCompta
{
    public const SOURCE_HARPAGS = 'harpags';

    public const SOURCE_CAISSE = 'caisse';

    public const SOURCE_TOUT = 'tout';

    public const SOURCE_RECHARGEMENTS = 'rechargements';

    public const SOURCE_LIBRES = 'libres';

    public const SOURCES = [self::SOURCE_TOUT, self::SOURCE_CAISSE, self::SOURCE_HARPAGS, self::SOURCE_RECHARGEMENTS, self::SOURCE_LIBRES];

    /** Les sources qui n'ont pas de service (le filtre « Service » ne s'y applique pas). */
    public const SOURCES_SANS_SERVICE = [self::SOURCE_RECHARGEMENTS, self::SOURCE_LIBRES];

    /** Les types de mouvement qui rechargent un compte. */
    public const TYPES_RECHARGEMENT = [TypeMouvement::RechargeCb, TypeMouvement::ApproEspeces, TypeMouvement::ApproCheque, TypeMouvement::ApproVirement];

    /** Le moyen d'un rechargement, tel que la compta le lit (selon le type et le canal). */
    public static function moyenDeRechargement(TypeMouvement $type, Canal $canal): string
    {
        return match (true) {
            $type === TypeMouvement::RechargeCb && $canal === Canal::Prestataire => 'HelloAsso (en ligne)',
            $type === TypeMouvement::RechargeCb && $canal === Canal::Harpags => 'CB (TPE des harpag’s)',
            $type === TypeMouvement::RechargeCb => 'CB (autre)',
            $type === TypeMouvement::ApproEspeces && $canal === Canal::Caisse => 'Liquide (au bar)',
            $type === TypeMouvement::ApproEspeces => 'Liquide',
            $type === TypeMouvement::ApproCheque => 'Chèque',
            $type === TypeMouvement::ApproVirement => 'Virement',
            default => $type->libelle(),
        };
    }

    /** Un rechargement, ou l'annulation d'un rechargement. */
    private function estRechargement(Builder $q): Builder
    {
        $types = array_map(fn (TypeMouvement $t) => $t->value, self::TYPES_RECHARGEMENT);

        return $q->whereIn('type', $types)
            ->orWhere(fn (Builder $q) => $q->where('type', TypeMouvement::Annulation->value)
                ->whereIn('annule_mouvement_id', fn ($s) => $s->select('id')->from('mouvements')->whereIn('type', $types)));
    }

    /** Un buquage libre de trésorier, ou son annulation. */
    private function estBuquageLibre(Builder $q): Builder
    {
        return $q->where('type', TypeMouvement::BuquageLibre->value)
            ->orWhere(fn (Builder $q) => $q->where('type', TypeMouvement::Annulation->value)
                ->whereIn('annule_mouvement_id', fn ($s) => $s->select('id')->from('mouvements')->where('type', TypeMouvement::BuquageLibre->value)));
    }

    /**
     * @param  string  $source  « harpags » (buquages faits par les harpag's), « caisse » (ventes des bars et leurs annulations) ou « tout »
     */
    private function requete(Entite $entite, CarbonInterface $debut, CarbonInterface $fin, ?int $serviceId, string $source = self::SOURCE_HARPAGS): Builder
    {
        $caisse = fn (Builder $q) => $q->whereIn('canal', [Canal::Caisse->value, Canal::Micromarche->value])->whereIn('type', [TypeMouvement::Conso->value, TypeMouvement::Annulation->value]);

        // Les buquages harpag's, sans la CB encaissée par les harpag's (un rechargement).
        $harpags = fn (Builder $q) => $q->where('canal', Canal::Harpags->value)->whereNot(fn (Builder $q) => $this->estRechargement($q));

        return Mouvement::de($entite)
            ->where(fn (Builder $q) => match ($source) {
                self::SOURCE_CAISSE => $q->where($caisse),
                self::SOURCE_TOUT => $q->where($harpags)->orWhere($caisse),
                self::SOURCE_RECHARGEMENTS => $this->estRechargement($q),
                self::SOURCE_LIBRES => $this->estBuquageLibre($q),
                default => $q->where($harpags),
            })
            ->whereBetween('effectue_le', [Horloge::debutDuJour($debut), Horloge::finDuJour($fin)])
            ->when($serviceId, fn (Builder $q) => $q->where('pians_id', $serviceId));
    }

    /**
     * Net par service : ce qui a été buqué, moins ce qui a été annulé.
     *
     * @return Collection<int, array{service: string, buque: int, annule: int, net: int, nombre: int}> en centimes, positifs
     */
    public function bilanParService(Entite $entite, CarbonInterface $debut, CarbonInterface $fin, ?int $serviceId = null, string $source = self::SOURCE_HARPAGS): Collection
    {
        if (in_array($source, self::SOURCES_SANS_SERVICE, true)) {
            return collect();
        }

        $lignes = $this->requete($entite, $debut, $fin, $serviceId, $source)
            ->selectRaw('pians_id, SUM(CASE WHEN montant_centimes < 0 THEN -montant_centimes ELSE 0 END) AS buque, SUM(CASE WHEN montant_centimes > 0 THEN montant_centimes ELSE 0 END) AS annule, COUNT(CASE WHEN montant_centimes < 0 THEN 1 END) AS nombre')
            ->groupBy('pians_id')
            ->get();

        $noms = Pians::whereIn('id', $lignes->pluck('pians_id')->filter())->pluck('nom', 'id');

        return $lignes
            ->map(fn ($l) => [
                'service' => $l->pians_id ? ($noms[$l->pians_id] ?? 'Service n° '.$l->pians_id) : 'Sans service',
                'buque' => (int) $l->buque,
                'annule' => (int) $l->annule,
                'net' => (int) $l->buque - (int) $l->annule,
                'nombre' => (int) $l->nombre,
            ])
            ->sortBy('service', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
    }

    /**
     * Les rechargements par moyen : reçu, annulé, net. Une annulation compte
     * pour le moyen du rechargement qu'elle annule.
     *
     * @return Collection<int, array{moyen: string, recu: int, annule: int, net: int, nombre: int}> en centimes, positifs
     */
    public function bilanRechargements(Entite $entite, CarbonInterface $debut, CarbonInterface $fin): Collection
    {
        $lignes = [];
        $this->requete($entite, $debut, $fin, null, self::SOURCE_RECHARGEMENTS)->chunkById(500, function (Collection $mouvements) use ($entite, &$lignes) {
            $origines = Mouvement::de($entite)->whereIn('id', $mouvements->pluck('annule_mouvement_id')->filter()->unique())->get()->keyBy('id');

            foreach ($mouvements as $m) {
                $origine = $m->type === TypeMouvement::Annulation ? $origines->get($m->annule_mouvement_id) : $m;
                if (! $origine) {
                    continue;
                }
                $moyen = self::moyenDeRechargement($origine->type, $origine->canal);
                $lignes[$moyen] ??= ['moyen' => $moyen, 'recu' => 0, 'annule' => 0, 'net' => 0, 'nombre' => 0];
                if ($m->type === TypeMouvement::Annulation) {
                    $lignes[$moyen]['annule'] += -$m->montant_centimes;
                } else {
                    $lignes[$moyen]['recu'] += $m->montant_centimes;
                    $lignes[$moyen]['nombre']++;
                }
                $lignes[$moyen]['net'] += $m->montant_centimes;
            }
        });

        return collect($lignes)->sortBy('moyen', SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    /**
     * Les buquages libres : débits d'un côté, crédits de l'autre, avec ce qui
     * a été annulé. Une annulation compte pour le sens du buquage qu'elle annule.
     *
     * @return Collection<int, array{sens: string, nombre: int, montant: int, annule: int, net: int}> en centimes, positifs
     */
    public function bilanLibres(Entite $entite, CarbonInterface $debut, CarbonInterface $fin): Collection
    {
        $lignes = [
            'debit' => ['sens' => 'Débits', 'nombre' => 0, 'montant' => 0, 'annule' => 0, 'net' => 0],
            'credit' => ['sens' => 'Crédits', 'nombre' => 0, 'montant' => 0, 'annule' => 0, 'net' => 0],
        ];

        $this->requete($entite, $debut, $fin, null, self::SOURCE_LIBRES)->chunkById(500, function (Collection $mouvements) use (&$lignes) {
            foreach ($mouvements as $m) {
                $annulation = $m->type === TypeMouvement::Annulation;
                // Le sens du buquage d'origine : une annulation a le signe inverse.
                $cle = ($annulation ? -$m->montant_centimes : $m->montant_centimes) < 0 ? 'debit' : 'credit';
                $valeur = abs($m->montant_centimes);
                if ($annulation) {
                    $lignes[$cle]['annule'] += $valeur;
                    $lignes[$cle]['net'] -= $valeur;
                } else {
                    $lignes[$cle]['montant'] += $valeur;
                    $lignes[$cle]['nombre']++;
                    $lignes[$cle]['net'] += $valeur;
                }
            }
        });

        return collect(array_values($lignes));
    }

    public function bilanCsv(Entite $entite, CarbonInterface $debut, CarbonInterface $fin, ?int $serviceId = null, string $source = self::SOURCE_HARPAGS): string
    {
        if ($source === self::SOURCE_RECHARGEMENTS) {
            $bilan = $this->bilanRechargements($entite, $debut, $fin);
            $csv = EcritureCsv::entete(['Moyen', 'Nombre de rechargements', 'Reçu (€)', 'Annulé (€)', 'Net (€)']);
            foreach ($bilan as $l) {
                $csv .= EcritureCsv::ligne([$l['moyen'], $l['nombre'], EcritureCsv::euros($l['recu']), EcritureCsv::euros($l['annule']), EcritureCsv::euros($l['net'])]);
            }

            return $csv.EcritureCsv::ligne(['Total', $bilan->sum('nombre'), EcritureCsv::euros($bilan->sum('recu')), EcritureCsv::euros($bilan->sum('annule')), EcritureCsv::euros($bilan->sum('net'))]);
        }

        if ($source === self::SOURCE_LIBRES) {
            $csv = EcritureCsv::entete(['Sens', 'Nombre de buquages libres', 'Montant (€)', 'Annulé (€)', 'Net (€)']);
            foreach ($this->bilanLibres($entite, $debut, $fin) as $l) {
                $csv .= EcritureCsv::ligne([$l['sens'], $l['nombre'], EcritureCsv::euros($l['montant']), EcritureCsv::euros($l['annule']), EcritureCsv::euros($l['net'])]);
            }

            return $csv;
        }

        $bilan = $this->bilanParService($entite, $debut, $fin, $serviceId, $source);
        $csv = EcritureCsv::entete(['Service', 'Nombre de buquages', 'Buqué (€)', 'Annulé (€)', 'Net (€)']);

        foreach ($bilan as $l) {
            $csv .= EcritureCsv::ligne([$l['service'], $l['nombre'], EcritureCsv::euros($l['buque']), EcritureCsv::euros($l['annule']), EcritureCsv::euros($l['net'])]);
        }
        $csv .= EcritureCsv::ligne(['Total', $bilan->sum('nombre'), EcritureCsv::euros($bilan->sum('buque')), EcritureCsv::euros($bilan->sum('annule')), EcritureCsv::euros($bilan->sum('net'))]);

        return $csv;
    }

    /**
     * Le détail, ligne par ligne, écrit par morceaux pour ne pas charger toute
     * une année en mémoire.
     *
     * @param  callable(string): void  $ecrire
     */
    public function ecrireMouvementsCsv(Entite $entite, CarbonInterface $debut, CarbonInterface $fin, ?int $serviceId, callable $ecrire, string $source = self::SOURCE_HARPAGS): int
    {
        $ecrire(EcritureCsv::entete(['N°', 'Date', 'Type', 'Service', 'Buque', "Fam's", "Prom's", 'Montant (€)', 'Description', 'Saisi par', 'Origine', 'Lot', 'Annule le n°']));
        $nombre = 0;

        $this->requete($entite, $debut, $fin, $serviceId, $source)->chunkById(500, function (Collection $mouvements) use ($ecrire, &$nombre) {
            $pgs = Pg::whereIn('id', $mouvements->pluck('pg_id')->merge($mouvements->pluck('operateur_pg_id'))->filter()->unique())->get()->keyBy('id');
            $services = Pians::whereIn('id', $mouvements->pluck('pians_id')->filter()->unique())->pluck('nom', 'id');

            foreach ($mouvements as $m) {
                $pg = $pgs->get($m->pg_id);
                $operateur = $pgs->get($m->operateur_pg_id);
                $ecrire(EcritureCsv::ligne([
                    $m->id,
                    Horloge::afficher($m->effectue_le, 'd/m/Y H:i'),
                    $m->type->libelle(),
                    $services[$m->pians_id] ?? '',
                    $pg?->anonymise_le ? 'Compte anonymisé n° '.$pg->id : $pg?->buque,
                    $pg?->anonymise_le ? '' : $pg?->fams,
                    $pg?->promo,
                    EcritureCsv::euros($m->montant_centimes),
                    $m->motif,
                    $operateur ? $operateur->nomAffiche() : '',
                    match ($m->canal) {
                        Canal::Caisse => 'Caisse du bar',
                        Canal::Micromarche => 'Micromarché',
                        Canal::Tresorerie => 'Trésorerie',
                        Canal::Prestataire => 'HelloAsso',
                        default => 'Harpag’s',
                    },
                    $m->lot_id,
                    $m->annule_mouvement_id,
                ]));
                $nombre++;
            }
        });

        return $nombre;
    }

    public function mouvementsCsv(Entite $entite, CarbonInterface $debut, CarbonInterface $fin, ?int $serviceId = null, string $source = self::SOURCE_HARPAGS): string
    {
        $sortie = '';
        $this->ecrireMouvementsCsv($entite, $debut, $fin, $serviceId, function (string $morceau) use (&$sortie) {
            $sortie .= $morceau;
        }, $source);

        return $sortie;
    }
}
