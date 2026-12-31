<?php

namespace App\Domaines\Migration;

use App\Domaines\Argent\AncienBuquage;
use App\Domaines\Argent\Entite;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Reprend tous les buquages de l'ancienne base (table `buquage`) dans
 * `anciens_buquages`, sans toucher au journal ni aux soldes.
 *
 * Les totaux affichés suivent l'ancien MyTBK (pages/home/home.php) : dépensé =
 * somme des montants négatifs, litres = somme de volume_ml, lignes « ANNUL… »
 * exclues. Le compte (Asso ou MP) est celui du pian's qui a buqué ; un pian's
 * disparu de l'ancienne base compte sur l'Asso, sans nom de bar.
 */
class MigrationHistorique
{
    private const PAQUET = 1000;

    /**
     * À appeler dans la transaction de MigrationBuqueur, après les pian's et les PG.
     *
     * @param  string  $fuseau  fuseau dans lequel l'ancienne base notait ses dates
     */
    public function reprendre(RapportMigration $rapport, string $fuseau): void
    {
        $pg = DB::table('pg')->whereNotNull('ancien_id')->pluck('id', 'ancien_id');
        $bars = DB::table('pians')->whereNotNull('ancien_id')->get(['id', 'ancien_id', 'entite'])->keyBy('ancien_id');
        $ancienne = DB::connection(MigrationBuqueur::CONNEXION);

        $paquets = [];
        $attendu = [];
        foreach (Entite::cases() as $entite) {
            $paquets[$entite->value] = [];
            $attendu[$entite->value] = ['lignes' => 0, 'centimes' => 0, 'ml' => 0];
        }

        foreach ($ancienne->table('buquage')->orderBy('id_buquage')->lazyById(self::PAQUET, 'id_buquage') as $ligne) {
            $rapport->historiqueLues++;

            $pgId = $pg[$ligne->id_pg] ?? null;
            if ($pgId === null) {
                $rapport->historiqueSansPg++;

                continue;
            }

            $bar = $bars[$ligne->id_pians] ?? null;
            if ($bar === null) {
                $rapport->historiqueSansBar++;
            }
            $entite = $bar ? (int) $bar->entite : Entite::Asso->value;

            $description = (string) ($ligne->description ?? '');
            $annule = stripos($description, 'ANNUL') === 0;
            $centimes = (int) round((float) $ligne->montant * 100);
            $ml = (int) round((float) ($ligne->volume_ml ?? 0));
            if ($ml < 0) {
                $ml = 0;
            }

            if (! $annule) {
                $attendu[$entite]['centimes'] += max(0, -$centimes);
                $attendu[$entite]['ml'] += $ml;
            }
            $attendu[$entite]['lignes']++;

            $paquets[$entite][] = [
                'pg_id' => $pgId,
                'pians_id' => $bar?->id,
                'ancien_id' => $ligne->id_buquage,
                'montant_centimes' => $centimes,
                'volume_ml' => $ml,
                'description' => $description === '' ? null : $description,
                'annule' => $annule,
                'effectue_le' => $this->enUtc($ligne->date, $fuseau),
            ];

            if (count($paquets[$entite]) >= self::PAQUET) {
                $this->inserer(Entite::from($entite), $paquets[$entite]);
                $paquets[$entite] = [];
            }
        }

        foreach (Entite::cases() as $entite) {
            $this->inserer($entite, $paquets[$entite->value]);
            $this->verifier($rapport, $entite, $attendu[$entite->value]);
        }
    }

    /** @param list<array<string, mixed>> $lignes */
    private function inserer(Entite $entite, array $lignes): void
    {
        if ($lignes !== []) {
            AncienBuquage::de($entite)->insert($lignes);
        }
    }

    private function enUtc(?string $date, string $fuseau): string
    {
        if (! $date || str_starts_with($date, '0000')) {
            throw new RuntimeException('Un buquage de l’ancienne base n’a pas de date lisible.');
        }

        return Carbon::parse($date, $fuseau)->utc()->format('Y-m-d H:i:s');
    }

    /**
     * Relit ce qui est enregistré et le compare à ce qui a été lu.
     *
     * @param  array{lignes: int, centimes: int, ml: int}  $attendu
     */
    private function verifier(RapportMigration $rapport, Entite $entite, array $attendu): void
    {
        $valides = fn () => AncienBuquage::de($entite)->where('annule', false);
        $repris = [
            'lignes' => AncienBuquage::de($entite)->count(),
            'centimes' => -(int) $valides()->where('montant_centimes', '<', 0)->sum('montant_centimes'),
            'ml' => (int) $valides()->sum('volume_ml'),
        ];

        if ($repris !== $attendu) {
            throw new RuntimeException("L'historique enregistré sur le compte {$entite->libelle()} ne correspond pas à ce qui a été lu : rien n'est enregistré.");
        }

        $rapport->historiqueLignes[$entite->value] = $repris['lignes'];
        $rapport->historiqueDepenseCentimes[$entite->value] = $repris['centimes'];
        $rapport->historiqueVolumeMl[$entite->value] = $repris['ml'];
    }
}
