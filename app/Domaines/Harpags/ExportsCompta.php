<?php

namespace App\Domaines\Harpags;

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
 */
class ExportsCompta
{
    public const SOURCE_HARPAGS = 'harpags';

    public const SOURCE_CAISSE = 'caisse';

    public const SOURCE_TOUT = 'tout';

    /**
     * @param  string  $source  « harpags » (buquages faits par les harpag's), « caisse » (ventes des bars et leurs annulations) ou « tout »
     */
    private function requete(Entite $entite, CarbonInterface $debut, CarbonInterface $fin, ?int $serviceId, string $source = self::SOURCE_HARPAGS): Builder
    {
        $caisse = fn (Builder $q) => $q->whereIn('canal', [Canal::Caisse->value, Canal::Micromarche->value])->whereIn('type', [TypeMouvement::Conso->value, TypeMouvement::Annulation->value]);

        // Les rechargements en ligne (canal prestataire) sont à la compta comme les saisies des harpag's.
        $harpags = [Canal::Harpags->value, Canal::Prestataire->value];

        return Mouvement::de($entite)
            ->where(fn (Builder $q) => match ($source) {
                self::SOURCE_CAISSE => $q->where($caisse),
                self::SOURCE_TOUT => $q->whereIn('canal', $harpags)->orWhere($caisse),
                default => $q->whereIn('canal', $harpags),
            })
            ->whereBetween('effectue_le', [$debut->copy()->startOfDay(), $fin->copy()->endOfDay()])
            ->when($serviceId, fn (Builder $q) => $q->where('pians_id', $serviceId));
    }

    /**
     * Net par service : ce qui a été buqué, moins ce qui a été annulé.
     *
     * @return Collection<int, array{service: string, buque: int, annule: int, net: int, nombre: int}> en centimes, positifs
     */
    public function bilanParService(Entite $entite, CarbonInterface $debut, CarbonInterface $fin, ?int $serviceId = null, string $source = self::SOURCE_HARPAGS): Collection
    {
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

    public function bilanCsv(Entite $entite, CarbonInterface $debut, CarbonInterface $fin, ?int $serviceId = null, string $source = self::SOURCE_HARPAGS): string
    {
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
                    $m->effectue_le->format('d/m/Y H:i'),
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
                        Canal::Prestataire => 'Rechargement en ligne',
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
