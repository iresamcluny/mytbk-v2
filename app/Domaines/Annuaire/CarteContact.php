<?php

namespace App\Domaines\Annuaire;

use App\Domaines\Reglages\Reglages;
use Illuminate\Support\Collection;

/**
 * V-cards (.vcf) d'une prom's, générées depuis l'annuaire : plus de fichier
 * à tenir à jour, et un numéro masqué par son PG n'y est jamais (Telephone::visible).
 */
class CarteContact
{
    public function __construct(private Telephone $telephones) {}

    /**
     * Les prom's proposées : les plus récentes parmi les comptes non anonymisés
     * (autant que le réglage exances.nombre_promos).
     *
     * @return list<string>
     */
    public function promos(): array
    {
        return Pg::query()->whereNull('anonymise_le')->whereNotNull('promo')->where('promo', '!=', '')
            ->distinct()->pluck('promo')
            ->sortByDesc(fn ($p) => (int) $p)
            ->take((int) Reglages::valeur('exances.nombre_promos'))
            ->values()->all();
    }

    /** Le contenu du fichier .vcf, ou null si la prom's n'existe pas. */
    public function pourPromo(string $promo): ?string
    {
        $pgs = Pg::query()->whereNull('anonymise_le')->where('promo', $promo)->orderBy('fams')->orderBy('id')->get();
        if ($pgs->isEmpty()) {
            return null;
        }

        return $this->fichier($pgs);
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
