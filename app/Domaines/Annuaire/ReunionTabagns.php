<?php

namespace App\Domaines\Annuaire;

use App\Domaines\Historique\Historique;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Réunit deux tabagn's qui sont le même campus sous deux noms (KIN et Ai).
 * Seul `pg.tbk` change : ni les soldes, ni les rôles, ni les connexions.
 * L'ancien nom de chaque PG est noté dans l'historique, ce qui permet de
 * revenir en arrière. Commande : `mytbk:reunir-tabagns`.
 */
class ReunionTabagns
{
    private const ACTION = 'compte.tabagns_change';

    /**
     * Le nom à garder pour un tabagn's écrit dans un import ou une fiche
     * (config `mytbk.tabagns_reunis`) : un import ne recrée pas l'ancien nom.
     */
    public static function nomActuel(?string $tbk): ?string
    {
        $tbk = trim((string) $tbk);

        foreach (config('mytbk.tabagns_reunis') as $ancien => $nouveau) {
            if (self::identiques($tbk, $ancien)) {
                return $nouveau;
            }
        }

        return $tbk ?: null;
    }

    /** @return Collection<int, Pg> */
    public function membres(string $tbk): Collection
    {
        // Comparé en PHP : le résultat ne dépend pas des règles de tri de la base.
        return Pg::query()->whereNotNull('tbk')->orderBy('id')->get()
            ->filter(fn (Pg $pg) => self::identiques($pg->tbk, $tbk))->values();
    }

    /**
     * Les PG qu'on ne distinguerait plus par leur fam's et leur prom's une fois
     * réunis : deux personnes différentes, ou une seule qui a deux comptes.
     *
     * @return list<array{ancien: Pg, nouveau: Pg, meme_buque: bool}>
     */
    public function conflits(string $ancien, string $nouveau): array
    {
        $dejaLa = $this->membres($nouveau)->groupBy(fn (Pg $pg) => $this->cle($pg));
        $conflits = [];

        foreach ($this->membres($ancien) as $pg) {
            if (trim((string) $pg->fams) === '') {
                continue;
            }
            foreach ($dejaLa->get($this->cle($pg), []) as $autre) {
                $conflits[] = ['ancien' => $pg, 'nouveau' => $autre, 'meme_buque' => self::identiques($pg->buque, $autre->buque)];
            }
        }

        return $conflits;
    }

    /** @return int le nombre de PG changés */
    public function reunir(string $ancien, string $nouveau, bool $malgreLesConflits = false): int
    {
        if (self::identiques($ancien, $nouveau)) {
            throw new RuntimeException('Les deux tabagn’s sont les mêmes.');
        }

        return DB::transaction(function () use ($ancien, $nouveau, $malgreLesConflits) {
            if (! $malgreLesConflits && $this->conflits($ancien, $nouveau) !== []) {
                throw new RuntimeException('Des PG des deux tabagn’s ont la même fam’s et la même prom’s.');
            }

            $membres = $this->membres($ancien);
            $membres->each(fn (Pg $pg) => $this->changer($pg, $nouveau));

            return $membres->count();
        });
    }

    /**
     * Retour en arrière : rend son ancien tabagn's à chaque PG déplacé par
     * `reunir`. Un PG modifié depuis, ou qui était déjà dans le nouveau, ne
     * bouge pas.
     *
     * @return int le nombre de PG changés
     */
    public function separer(string $ancien, string $nouveau): int
    {
        return DB::transaction(function () use ($ancien, $nouveau) {
            $changes = 0;

            foreach ($this->membres($nouveau) as $pg) {
                $dernier = Historique::de($pg)->where('action', self::ACTION)->first()?->details;
                if ($dernier && self::identiques($dernier['avant'], $ancien) && self::identiques($dernier['apres'], $nouveau)) {
                    $this->changer($pg, $dernier['avant']);
                    $changes++;
                }
            }

            return $changes;
        });
    }

    private function changer(Pg $pg, string $tbk): void
    {
        $avant = $pg->tbk;
        $pg->update(['tbk' => $tbk]);
        Historique::noter(self::ACTION, $pg, ['avant' => $avant, 'apres' => $tbk]);
    }

    private function cle(Pg $pg): string
    {
        return str_replace(' ', '', (string) $pg->fams).'|'.trim((string) $pg->promo);
    }

    private static function identiques(?string $a, ?string $b): bool
    {
        return mb_strtolower(trim((string) $a)) === mb_strtolower(trim((string) $b));
    }
}
