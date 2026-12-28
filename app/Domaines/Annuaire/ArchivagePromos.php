<?php

namespace App\Domaines\Annuaire;

use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Solde;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Permission;
use App\Domaines\Historique\Historique;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Archive les comptes des prom's qui ne sont plus à l'école, sauf celles qu'on
 * garde (« Cl224 »). Rien n'est effacé : soldes, mouvements et rôles restent,
 * et `annuler` rend les comptes tels qu'ils étaient.
 * Commande : `mytbk:archiver-promos`.
 *
 * Jamais touchés : un PG dont un rôle donne une responsabilité (sinon un
 * trésorier ou un admin perd l'accès), et un compte sans prom's (compte de
 * service, démo, temporaire). Une ancienne boquette sans droit ne protège pas.
 */
class ArchivagePromos
{
    /** Écrit sur chaque compte archivé ici : c'est ce qui permet de revenir en arrière. */
    public const MOTIF = 'Prom’s archivée';

    /** Ces permissions ouvrent une page à un PG, elles ne lui confient rien. */
    private const SANS_RESPONSABILITE = [Permission::VoirTuysse->value, Permission::VoirQveur->value, Permission::AcheterALaBoutique->value];

    /**
     * Qui serait archivé, et qui ne le serait pas alors que sa prom's n'est pas gardée.
     *
     * @param  list<string>  $gardees  par exemple ['Cl224', 'Cl225']
     * @return array{a_archiver: Collection<int, Pg>, avec_role: Collection<int, Pg>, sans_promo: Collection<int, Pg>, gardes: Collection<int, Pg>}
     */
    public function plan(array $gardees): array
    {
        $gardees = array_map(self::cle(...), $gardees);
        $avecRole = MembreRole::with('niveau')->get()
            ->filter(fn (MembreRole $m) => array_diff($m->niveau->permissions, self::SANS_RESPONSABILITE) !== [])->pluck('pg_id')->flip();

        $plan = ['a_archiver' => collect(), 'avec_role' => collect(), 'sans_promo' => collect(), 'gardes' => collect()];
        foreach (Pg::query()->whereNull('anonymise_le')->where('etat', EtatCompte::Actif->value)->orderBy('id')->get() as $pg) {
            $groupe = match (true) {
                blank($pg->promo) => 'sans_promo',
                in_array(self::cle($pg->promsAvecTbk()), $gardees, true) => 'gardes',
                $avecRole->has($pg->id) => 'avec_role',
                default => 'a_archiver',
            };
            $plan[$groupe]->push($pg);
        }

        return $plan;
    }

    /**
     * L'argent qui reste sur ces comptes, entité par entité : l'archivage ne le
     * rend pas, le trésorier doit savoir combien il y en a.
     *
     * @param  Collection<int, Pg>  $pgs
     * @return array<string, array{positifs: int, du: int, negatifs: int, doivent: int}>
     */
    public function soldes(Collection $pgs): array
    {
        $bilan = [];
        foreach (Entite::cases() as $entite) {
            $soldes = Solde::de($entite)->where('solde_centimes', '!=', 0)->pluck('solde_centimes', 'pg_id')
                ->intersectByKeys($pgs->pluck('id')->flip())->map(fn ($c) => (int) $c);
            [$positifs, $negatifs] = $soldes->partition(fn (int $c) => $c > 0);
            $bilan[$entite->libelle()] = ['positifs' => $positifs->count(), 'du' => (int) $positifs->sum(), 'negatifs' => $negatifs->count(), 'doivent' => -(int) $negatifs->sum()];
        }

        return $bilan;
    }

    /**
     * @param  list<string>  $gardees
     * @return int le nombre de comptes archivés
     */
    public function archiver(array $gardees): int
    {
        return $this->changer($this->plan($gardees)['a_archiver'], EtatCompte::Archive, self::MOTIF);
    }

    /** Retour en arrière : réactive les comptes archivés par `archiver`, et seulement eux. */
    public function annuler(): int
    {
        return $this->changer($this->archivesIci(), EtatCompte::Actif, null);
    }

    /** @return Collection<int, Pg> */
    public function archivesIci(): Collection
    {
        return Pg::query()->whereNull('anonymise_le')->where('etat', EtatCompte::Archive->value)->where('motif_etat', self::MOTIF)->orderBy('id')->get();
    }

    /** @param  Collection<int, Pg>  $pgs */
    private function changer(Collection $pgs, EtatCompte $etat, ?string $motif): int
    {
        return DB::transaction(function () use ($pgs, $etat, $motif) {
            foreach ($pgs as $pg) {
                $avant = $pg->etat;
                $pg->update(['etat' => $etat, 'motif_etat' => $motif]);
                Historique::noter('compte.etat', $pg, ['avant' => $avant->value, 'apres' => $etat->value, 'motif' => $motif ?? 'Archivage annulé']);
            }

            return $pgs->count();
        });
    }

    /** « 224 CL », « Cl224 » et « cl 224 » désignent la même prom's. */
    private static function cle(string $proms): string
    {
        preg_match('/\d+/', $proms, $annee);
        preg_match('/\p{L}+/u', $proms, $tbk);

        return mb_strtolower($tbk[0] ?? '').($annee[0] ?? '');
    }
}
