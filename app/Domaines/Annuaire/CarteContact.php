<?php

namespace App\Domaines\Annuaire;

use App\Domaines\Droits\MembreRole;
use Illuminate\Support\Collection;

/**
 * V-cards (.vcf) de prom's ou de rôles, générées depuis l'annuaire : plus de fichier
 * à tenir à jour, et un numéro masqué par son PG n'y est jamais (Telephone::visible).
 */
class CarteContact
{
    public function __construct(private Telephone $telephones) {}

    /**
     * Toutes les prom's des comptes non anonymisés, la plus récente d'abord.
     *
     * @return list<string>
     */
    public function promos(): array
    {
        return Pg::query()->whereNull('anonymise_le')->whereNotNull('promo')->where('promo', '!=', '')
            ->distinct()->pluck('promo')
            ->sortByDesc(fn ($p) => (int) $p)
            ->values()->all();
    }

    /**
     * Un seul fichier .vcf pour les prom's et les rôles cochés (chaque PG une
     * fois), ou null si personne ne correspond.
     *
     * @param  list<string>  $promos
     * @param  list<int>  $roles
     */
    public function pour(array $promos, array $roles): ?string
    {
        if ($promos === [] && $roles === []) {
            return null;
        }

        $pgs = Pg::query()->whereNull('anonymise_le')
            ->where(fn ($q) => $q->whereIn('promo', $promos)
                ->orWhereIn('id', MembreRole::query()->whereIn('role_id', $roles)
                    ->whereHas('role', fn ($q) => $q->dansAnnuaire())->select('pg_id')))
            ->orderBy('fams')->orderBy('id')->get();

        return $pgs->isEmpty() ? null : $this->fichier($pgs);
    }

    /** @param  Collection<int, Pg>  $pgs */
    private function fichier(Collection $pgs): string
    {
        $cartes = [];
        foreach ($pgs as $pg) {
            $numero = $this->telephones->visible($pg);
            if ($numero === null) {
                continue;
            }
            $cartes[] = implode("\r\n", [
                'BEGIN:VCARD',
                'VERSION:3.0',
                'N:'.$this->echapper((string) $pg->nom).';'.$this->echapper((string) $pg->buque ?: (string) $pg->prenom).';;;',
                'FN:'.$this->echapper($pg->nomAffiche()),
                'ORG:Gadz\'Arts',
                'TEL;TYPE=CELL:'.$this->echapper($numero),
                'END:VCARD',
            ]);
        }

        return implode("\r\n", $cartes).($cartes ? "\r\n" : '');
    }

    private function echapper(string $texte): string
    {
        return str_replace(['\\', ';', ',', "\n", "\r"], ['\\\\', '\;', '\,', '\n', ''], $texte);
    }
}
