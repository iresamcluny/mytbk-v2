<?php

namespace App\Domaines\Harpags;

use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Solde;
use App\Domaines\Boutique\BoutiqueArticle;
use App\Domaines\Caisse\VenteHorsLigne;
use App\Domaines\Pians\Pians;
use App\Domaines\Stats\StatsDuBar;
use App\Domaines\Stock\Stock;
use Illuminate\Support\Collection;

/**
 * L'espace où les harpag's suivent tous les pian's de leur entité : les
 * ventes, les stocks et l'encours, avec leurs exports (demande d'Adrien,
 * 28/12/2026).
 *
 * Lecture seule. Une série de l'Asso ne voit que l'Asso, une série du MP que
 * le MP : tout part de l'entité, jamais d'un bar pris seul.
 *
 * « Encours » = le montant du stock, au prix d'achat moyen (précision
 * d'Adrien, 28/12/2026). L'e-boutique n'y est pas : le site ne connaît pas
 * ses prix d'achat.
 *
 * Les ventes sont celles des stats de chaque bar (StatsDuBar) : mêmes règles,
 * donc mêmes chiffres. Un bar supprimé garde ses ventes passées, mais son
 * stock n'est plus compté.
 */
class SuiviDesBars
{
    public function __construct(private StatsDuBar $stats, private Stock $stock) {}

    /** @return Collection<int, Pians> tous les pian's de l'entité, supprimés compris */
    public function bars(Entite $entite): Collection
    {
        return Pians::where('entite', $entite->value)->orderBy('nom')->get();
    }

    /**
     * Une ligne par pian's : ses ventes sur la période, son encours
     * (stockCentimes) et ce qu'il a à régler aujourd'hui. Un bar supprimé n'apparaît que s'il a vendu ou
     * s'il reste quelque chose à régler.
     *
     * @return Collection<int, array{
     *     bar: Pians, buquages: int, centimes: int, centilitres: int, stockCentimes: int, aRacheter: int,
     *     listes: int, listesCentimes: int, horsLigne: int, horsLigneCentimes: int
     * }>
     */
    public function parBar(Entite $entite, string $debut, string $fin): Collection
    {
        $buquages = $this->stats->buquages($entite, $debut, $fin)
            ->groupBy('m.pians_id')
            ->selectRaw('m.pians_id, COUNT(*) as nombre')
            ->pluck('nombre', 'pians_id');
        $ventes = $this->ventes($entite, $debut, $fin)->groupBy(fn (array $l) => $l['bar']->id);
        $stocks = $this->stocks($entite)->groupBy(fn (array $l) => $l['bar']->id);
        $listes = $this->listesEnAttente($entite);
        $horsLigne = $this->ventesHorsLigneARegler($entite);

        return $this->bars($entite)
            ->map(fn (Pians $bar) => [
                'bar' => $bar,
                'buquages' => (int) ($buquages[$bar->id] ?? 0),
                'centimes' => (int) $ventes->get($bar->id, collect())->sum('centimes'),
                'centilitres' => (int) $ventes->get($bar->id, collect())->sum('centilitres'),
                'stockCentimes' => (int) $stocks->get($bar->id, collect())->sum('valeur'),
                'aRacheter' => $stocks->get($bar->id, collect())->where('alerte', true)->count(),
                'listes' => $listes[$bar->id]['nombre'] ?? 0,
                'listesCentimes' => $listes[$bar->id]['centimes'] ?? 0,
                'horsLigne' => $horsLigne[$bar->id]['nombre'] ?? 0,
                'horsLigneCentimes' => $horsLigne[$bar->id]['centimes'] ?? 0,
            ])
            ->filter(fn (array $l) => $l['bar']->actif || $l['buquages'] > 0 || $l['listes'] > 0 || $l['horsLigne'] > 0)
            ->values();
    }

    /**
     * Les ventes par pian's et par conso, la plus vendue d'abord.
     *
     * @return Collection<int, array{bar: Pians, libelle: string, quantite: int, centimes: int, centilitres: int}>
     */
    public function ventes(Entite $entite, string $debut, string $fin, ?Pians $bar = null): Collection
    {
        $bars = $this->bars($entite)->keyBy('id');
        $rangs = $bars->keys()->flip();

        return $this->stats->buquages($entite, $debut, $fin)
            ->when($bar, fn ($q) => $q->where('m.pians_id', $bar->id))
            ->join('buquage_lignes as l', 'l.mouvement_id', '=', 'm.id')
            ->groupBy('m.pians_id', 'l.libelle')
            ->selectRaw('m.pians_id, l.libelle, SUM(l.quantite) as quantite, SUM(l.quantite * l.prix_unitaire_centimes) as centimes, SUM(l.quantite * COALESCE(l.volume_cl, 0)) as centilitres')
            ->get()
            ->filter(fn ($l) => $bars->has($l->pians_id))
            ->map(fn ($l) => [
                'bar' => $bars[$l->pians_id],
                'libelle' => (string) $l->libelle,
                'quantite' => (int) $l->quantite,
                'centimes' => (int) $l->centimes,
                'centilitres' => (int) $l->centilitres,
            ])
            // Les bars dans l'ordre de bars(), puis la conso la plus vendue.
            ->sortBy([fn (array $a, array $b) => $rangs[$a['bar']->id] <=> $rangs[$b['bar']->id], ['quantite', 'desc'], ['libelle', 'asc']])
            ->values();
    }

    /**
     * Le stock de tous les pian's en service, article par article. Les
     * articles de l'e-boutique y sont aussi : ils se comptent à part et n'ont
     * pas de prix d'achat, donc pas de valeur.
     *
     * @return Collection<int, array{bar: Pians, cle: string, nom: string, unite: string, seuil: int, quantite: int, prixAchat: ?int, valeur: int, alerte: bool}>
     */
    public function stocks(Entite $entite, ?Pians $bar = null): Collection
    {
        $bars = $this->bars($entite)
            ->where('actif', true)
            ->when($bar, fn (Collection $c) => $c->where('id', $bar->id))
            ->keyBy('id');
        $rangs = $bars->keys()->flip();

        $articles = $this->stock->etatDesBars($bars->keys()->all())->map(fn (array $l) => [
            'bar' => $bars[$l['article']->pians_id],
            'cle' => 'article-'.$l['article']->id,
            'nom' => $l['article']->nom,
            'unite' => $l['article']->unite,
            'seuil' => $l['article']->seuil_alerte,
            'quantite' => $l['quantite'],
            'prixAchat' => $l['prixAchat'],
            'valeur' => $l['valeur'],
            'alerte' => $l['alerte'],
        ]);
        $boutique = BoutiqueArticle::whereIn('pians_id', $bars->keys())->where('actif', true)->orderBy('nom')->get()->map(fn (BoutiqueArticle $a) => [
            'bar' => $bars[$a->pians_id],
            'cle' => 'boutique-'.$a->id,
            'nom' => $a->nom.' (e-boutique)',
            'unite' => 'article',
            'seuil' => 0,
            'quantite' => $a->stock,
            'prixAchat' => null,
            'valeur' => 0,
            'alerte' => false,
        ]);

        return $articles->concat($boutique)
            // Les bars dans l'ordre de bars() ; les articles sont déjà triés par nom.
            ->sortBy(fn (array $l) => $rangs[$l['bar']->id])
            ->values();
    }

    /**
     * Où en est l'entité aujourd'hui : l'encours d'abord (la valeur du
     * stock), puis l'argent des PG, les negat'ss, les listes de buquage qui
     * attendent les harpag's et les ventes hors ligne refusées, à régler par
     * le bar.
     *
     * @return array<string, array{libelle: string, nombre: int, centimes: int}> montants positifs, en centimes
     */
    public function situation(Entite $entite): array
    {
        $soldes = Solde::de($entite)->toBase()->selectRaw(
            'COUNT(CASE WHEN solde_centimes > 0 THEN 1 END) as positifs, COALESCE(SUM(CASE WHEN solde_centimes > 0 THEN solde_centimes ELSE 0 END), 0) as avoirs, '
            .'COUNT(CASE WHEN solde_centimes < 0 THEN 1 END) as negatifs, COALESCE(SUM(CASE WHEN solde_centimes < 0 THEN -solde_centimes ELSE 0 END), 0) as dettes'
        )->first();
        $listes = $this->listesEnAttente($entite);
        $horsLigne = $this->ventesHorsLigneARegler($entite);

        $enStock = $this->stocks($entite)->where('valeur', '>', 0);

        return [
            'stock' => ['libelle' => 'Encours (valeur du stock)', 'nombre' => $enStock->count(), 'centimes' => (int) $enStock->sum('valeur')],
            'avoirs' => ['libelle' => 'Argent des PG', 'nombre' => (int) $soldes->positifs, 'centimes' => (int) $soldes->avoirs],
            'negatss' => ['libelle' => 'Negat’ss', 'nombre' => (int) $soldes->negatifs, 'centimes' => (int) $soldes->dettes],
            'listes' => ['libelle' => 'Listes à valider', 'nombre' => (int) $listes->sum('nombre'), 'centimes' => (int) $listes->sum('centimes')],
            'horsLigne' => ['libelle' => 'Ventes hors ligne à régler', 'nombre' => (int) $horsLigne->sum('nombre'), 'centimes' => (int) $horsLigne->sum('centimes')],
        ];
    }

    /** @return Collection<int, array{nombre: int, centimes: int}> par pian's */
    private function listesEnAttente(Entite $entite): Collection
    {
        return ListeBuquage::with('lignes')
            ->where('entite', $entite->value)
            ->where('statut', StatutListe::EnAttente->value)
            ->get()
            ->groupBy('pians_id')
            ->map(fn (Collection $listes) => ['nombre' => $listes->count(), 'centimes' => (int) $listes->sum(fn (ListeBuquage $l) => $l->total())]);
    }

    /** @return Collection<int, array{nombre: int, centimes: int}> par pian's */
    private function ventesHorsLigneARegler(Entite $entite): Collection
    {
        return VenteHorsLigne::where('entite', $entite->value)
            ->where('statut', VenteHorsLigne::REFUSEE)
            ->toBase()
            ->groupBy('pians_id')
            ->selectRaw('pians_id, COUNT(*) as nombre, SUM(total_centimes) as centimes')
            ->get()
            ->mapWithKeys(fn ($l) => [$l->pians_id => ['nombre' => (int) $l->nombre, 'centimes' => (int) $l->centimes]]);
    }

    // --- Exports (CSV pour Excel ou LibreOffice) --------------------------------

    /** Une ligne par pian's, puis le total. */
    public function csvParBar(Entite $entite, string $debut, string $fin): string
    {
        $lignes = $this->parBar($entite, $debut, $fin);
        $csv = EcritureCsv::entete(['Bar', 'Buquages', 'Vendu (€)', 'Litres', 'Encours : valeur du stock (€)', 'Articles à racheter', 'Listes à valider', 'Listes à valider (€)', 'Ventes hors ligne à régler', 'Ventes hors ligne à régler (€)']);
        $ligne = fn (string $nom, callable $valeur) => EcritureCsv::ligne([
            $nom,
            $valeur('buquages'),
            EcritureCsv::euros($valeur('centimes')),
            $this->litres($valeur('centilitres')),
            EcritureCsv::euros($valeur('stockCentimes')),
            $valeur('aRacheter'),
            $valeur('listes'),
            EcritureCsv::euros($valeur('listesCentimes')),
            $valeur('horsLigne'),
            EcritureCsv::euros($valeur('horsLigneCentimes')),
        ]);

        foreach ($lignes as $l) {
            $csv .= $ligne($l['bar']->nom, fn (string $cle) => $l[$cle]);
        }

        return $csv.$ligne('Total', fn (string $cle) => (int) $lignes->sum($cle));
    }

    public function csvVentes(Entite $entite, string $debut, string $fin, ?Pians $bar = null): string
    {
        $csv = EcritureCsv::entete(['Bar', 'Conso', 'Quantité', 'Montant (€)', 'Litres']);
        foreach ($this->ventes($entite, $debut, $fin, $bar) as $l) {
            $csv .= EcritureCsv::ligne([$l['bar']->nom, $l['libelle'], $l['quantite'], EcritureCsv::euros($l['centimes']), $this->litres($l['centilitres'])]);
        }

        return $csv;
    }

    public function csvStocks(Entite $entite, ?Pians $bar = null): string
    {
        $csv = EcritureCsv::entete(['Bar', 'Article', 'Stock', 'Unité', 'Seuil', 'À racheter', 'Prix d’achat moyen (€)', 'Valeur (€)']);
        foreach ($this->stocks($entite, $bar) as $l) {
            $csv .= EcritureCsv::ligne([
                $l['bar']->nom,
                $l['nom'],
                $l['quantite'],
                $l['unite'],
                $l['seuil'] ?: '',
                $l['alerte'] ? 'oui' : '',
                $l['prixAchat'] === null ? '' : EcritureCsv::euros($l['prixAchat']),
                EcritureCsv::euros($l['valeur']),
            ]);
        }

        return $csv;
    }

    public function csvSituation(Entite $entite): string
    {
        $csv = EcritureCsv::entete(['Aujourd’hui', 'Nombre', 'Montant (€)']);
        foreach ($this->situation($entite) as $l) {
            $csv .= EcritureCsv::ligne([$l['libelle'], $l['nombre'], EcritureCsv::euros($l['centimes'])]);
        }

        return $csv;
    }

    private function litres(int $centilitres): string
    {
        return number_format($centilitres / 100, 2, ',', '');
    }
}
