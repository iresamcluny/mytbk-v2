<?php

namespace App\Domaines\Biaude;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Annuaire\RecherchePg;
use App\Domaines\Droits\Permission;
use App\Domaines\Historique\Historique;
use App\Domaines\Reglages\Reglages;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Montrer sa biaude, aux PG connectés seulement.
 *
 * - Par un LIEN : une copie figée, à une adresse impossible à deviner.
 * - Au ZAGRISOSCOPE : la page de toutes les biaudes partagées. Une seule par
 *   PG, avec son accord, retirable à tout moment. Une biaude modifiée ensuite
 *   n'est pas remontrée toute seule : le PG appuie sur « Mettre à jour ».
 *
 * La buque, la fam's et la prom's affichées sont celles du compte.
 */
class PartagesBiaude
{
    /** Un compte désactivé ou effacé n'est plus montré. */
    private const ETATS_MONTRES = [EtatCompte::Actif, EtatCompte::Bloque];

    public function __construct(private Apparences $apparences) {}

    /**
     * @param  array<string, UploadedFile>  $images
     *
     * @throws ApparenceRefusee
     */
    public function creerUnLien(Pg $pg, array $reglages, array $images): ApparenceBiaude
    {
        $maximum = (int) Reglages::valeur('biaude.liens_max');
        if ($this->liens($pg)->count() >= $maximum) {
            throw new ApparenceRefusee("Tes liens sont au complet ($maximum au plus) : supprimes-en un dans la bulle « Apparences ».");
        }

        return $this->apparences->enregistrer($pg, 'Lien '.uniqid(), $reglages, $images, Apparences::GENRE_LIEN);
    }

    /** @return Collection<int, ApparenceBiaude> le plus récent d'abord */
    public function liens(Pg $pg): Collection
    {
        return ApparenceBiaude::query()->where('pg_id', $pg->id)->where('genre', Apparences::GENRE_LIEN)->orderByDesc('id')->get();
    }

    /** Le compte de l'auteur permet-il de montrer sa biaude ? Elle revient si le compte est réactivé. */
    public function estMontree(int $pgId): bool
    {
        return Pg::query()->whereKey($pgId)->whereIn('etat', self::ETATS_MONTRES)->exists();
    }

    /** La copie montrée à cette adresse, ou null (retirée, ou compte désactivé). */
    public function trouver(string $jeton): ?ApparenceBiaude
    {
        $copie = ApparenceBiaude::query()->where('jeton', $jeton)->first();

        return $copie && $this->estMontree($copie->pg_id) ? $copie : null;
    }

    /**
     * Montre (ou remplace) sa biaude au Zagrisoscope. Les « j'aime » restent.
     *
     * @param  array<string, UploadedFile>  $images
     *
     * @throws ApparenceRefusee
     */
    public function partager(Pg $pg, array $reglages, array $images, bool $accord, bool $inspirer): PartageBiaude
    {
        if (! $accord) {
            throw new ApparenceRefusee('Coche d’abord que tu acceptes de montrer ta biaude aux autres PG.');
        }

        $copie = $this->apparences->enregistrer($pg, 'Zagrisoscope', $reglages, $images, Apparences::GENRE_ZAGRISOSCOPE);

        return PartageBiaude::updateOrCreate(['pg_id' => $pg->id], [
            'apparence_id' => $copie->id,
            'bande' => ($reglages['options']['bande'] ?? '') ?: null,
            'inspirer' => $inspirer,
            'accord_le' => now(),
        ]);
    }

    public function partageDe(Pg $pg): ?PartageBiaude
    {
        return PartageBiaude::query()->where('pg_id', $pg->id)->first();
    }

    public function peutModerer(Pg $pg): bool
    {
        return $pg->estAdminIresam() || $pg->aLaPermission(Permission::ModererZagrisoscope);
    }

    /** Retire une biaude du Zagrisoscope : la sienne, ou celle d'un autre si on modère (c'est alors noté). */
    public function retirer(PartageBiaude $partage, Pg $par): void
    {
        $sienne = $partage->pg_id === $par->id;
        abort_unless($sienne || $this->peutModerer($par), 403);

        if (! $sienne) {
            Historique::noter('biaude.retiree_du_zagrisoscope', $partage->pg);
        }
        $this->apparences->supprimer($partage->apparence); // le partage et ses « j'aime » partent avec (clés étrangères)
    }

    /** Aimer, ou ne plus aimer. On n'aime pas sa propre biaude. */
    public function aimer(PartageBiaude $partage, Pg $pg): void
    {
        if ($partage->pg_id === $pg->id || ! $this->estMontree($partage->pg_id)) {
            return;
        }
        if ($partage->jaime()->detach($pg->id) === 0) {
            $partage->jaime()->attach($pg->id, ['created_at' => now()]);
        }
    }

    /**
     * Les biaudes montrées, la plus récente d'abord.
     *
     * @param  array{recherche?: string, proms?: string, bande?: string, vue?: string}  $filtres
     */
    public function liste(Pg $pg, array $filtres): Builder
    {
        $recherche = trim($filtres['recherche'] ?? '');
        $proms = $filtres['proms'] ?? '';
        $bande = $filtres['bande'] ?? '';
        $maBande = $this->partageDe($pg)?->bande;

        return PartageBiaude::query()
            ->with(['pg', 'apparence'])
            ->whereHas('pg', fn (Builder $q) => $q->whereIn('etat', self::ETATS_MONTRES))
            ->withCount(['jaime', 'jaime as aimee' => fn (Builder $q) => $q->where('biaude_jaime.pg_id', $pg->id)])
            ->when(RecherchePg::assezLongue($recherche), fn (Builder $q) => $q->whereHas('pg', fn (Builder $q) => $q->recherche($recherche, false)))
            ->when($proms !== '', fn (Builder $q) => $q->whereRelation('pg', 'promo', $proms))
            ->when($bande !== '', fn (Builder $q) => $q->where('bande', $bande))
            ->when(($filtres['vue'] ?? '') === 'ma_proms', fn (Builder $q) => $q->whereRelation('pg', 'promo', $pg->promo))
            ->when(($filtres['vue'] ?? '') === 'ma_fams', fn (Builder $q) => $q->whereRelation('pg', 'fams', $pg->fams))
            ->when(($filtres['vue'] ?? '') === 'ma_bande', fn (Builder $q) => $q->where('bande', $maBande)->whereRelation('pg', 'promo', $pg->promo))
            ->when(($filtres['vue'] ?? '') === 'ma_bande_avant', fn (Builder $q) => $q->where('bande', $maBande)->whereRelation('pg', 'promo', '<', $pg->promo))
            ->orderByDesc('updated_at')->orderByDesc('id');
    }

    /** Les prom's qui montrent au moins une biaude, la plus récente d'abord. @return Collection<int, string> */
    public function proms(): Collection
    {
        return Pg::query()->whereIn('id', PartageBiaude::query()->select('pg_id'))->whereIn('etat', self::ETATS_MONTRES)->whereNotNull('promo')
            ->distinct()->orderByDesc('promo')->pluck('promo');
    }

    /** La plus aimée du mois en cours, ou null si personne n'a encore aimé. */
    public function biaudeDuMois(): ?PartageBiaude
    {
        $gagnante = DB::table('biaude_jaime')->where('biaude_jaime.created_at', '>=', now()->startOfMonth())
            ->join('biaude_partages', 'biaude_partages.id', '=', 'biaude_jaime.partage_id')
            ->join('pg', 'pg.id', '=', 'biaude_partages.pg_id')->whereIn('pg.etat', self::ETATS_MONTRES)
            ->selectRaw('partage_id, count(*) as combien, max(biaude_jaime.id) as dernier')
            ->groupBy('partage_id')->orderByDesc('combien')->orderBy('dernier')->first();

        return $gagnante ? PartageBiaude::query()->with(['pg', 'apparence'])->find($gagnante->partage_id) : null;
    }

    /** Ce qu'on peut reprendre d'une biaude dont l'auteur l'autorise : bande exclue, ses galons et ses couleurs, jamais ses images. */
    public function inspiration(PartageBiaude $partage): ?array
    {
        $options = $partage->apparence->reglages['options'] ?? null;
        if (! $partage->inspirer || $options === null || ! $this->estMontree($partage->pg_id)) {
            return null;
        }

        return [
            'galons' => array_values(array_filter($options['galons'], fn (array $g) => $g['style'] !== 'image')),
            'zones' => array_map(fn (array $zone) => $zone['couleur'], $options['zones']),
            'manches' => [
                'liees' => $options['manches']['liees'],
                ...collect(OptionsBiaude::MANCHES)->mapWithKeys(fn (string $m) => [$m => [
                    'coupes' => $options['manches'][$m]['coupes'],
                    'tranches' => array_map(fn (?string $t) => $t === 'image' ? null : $t, $options['manches'][$m]['tranches']),
                ]])->all(),
            ],
        ];
    }

    /** Pour « Mes données ». */
    public function pourMesDonnees(Pg $pg): array
    {
        $partage = $this->partageDe($pg);

        return [
            'au_zagrisoscope' => $partage ? [
                'accord_donne_le' => $partage->accord_le->toIso8601String(),
                'bande' => $partage->nomDeLaBande(),
                'les_autres_peuvent_s_en_inspirer' => $partage->inspirer,
                'jaime_recus' => $partage->jaime()->count(),
            ] : null,
            'biaudes_aimees' => DB::table('biaude_jaime')->join('biaude_partages', 'biaude_partages.id', '=', 'biaude_jaime.partage_id')
                ->join('pg', 'pg.id', '=', 'biaude_partages.pg_id')->where('biaude_jaime.pg_id', $pg->id)
                ->orderBy('biaude_jaime.id')->get(['pg.buque', 'biaude_jaime.created_at as le'])->map(fn ($l) => (array) $l)->all(),
        ];
    }

    /** Effacement du compte : ses « j'aime » partent ici, ses copies avec ses apparences (Apparences::oublier). */
    public function oublier(Pg $pg): void
    {
        DB::table('biaude_jaime')->where('pg_id', $pg->id)->delete();
    }
}
