<?php

namespace App\Domaines\Repro;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Caisse\GroupeProduits;
use App\Domaines\Caisse\Produit;
use App\Domaines\Historique\Historique;
use App\Domaines\Pians\Pians;
use App\Domaines\Reglages\Reglages;

/**
 * Le Repro (photocopies) d'un bar : format × couleur × recto/verso, puis
 * quantité (§ 5 bis).
 *
 * Le zident fixe une grille de prix (une feuille, ou une pièce pour les
 * options). Chaque ligne de la grille est une vraie conso (`Produit`) du bar :
 * la caisse ajoute donc « quantité × produit » au panier, et l'argent passe
 * par le même chemin que toute vente (Buqueur → Journal). Rien ici ne touche
 * à l'argent. Un prix à 0 = pas vendu (la conso est masquée).
 *
 * Une « feuille » recto-verso = une feuille imprimée des deux côtés.
 */
class Repro
{
    public const FORMATS = ['a5' => 'A5', 'a4' => 'A4', 'a3' => 'A3'];

    public const COULEURS = ['nb' => 'N&B', 'couleur' => 'Couleur'];

    public const FACES = ['recto' => 'Recto', 'rectoverso' => 'Recto-verso'];

    public const OPTIONS = ['plastification' => 'Plastification', 'enveloppe' => 'Enveloppe', 'trombi' => 'Trombi'];

    private const GROUPE = 'Repro détail';

    /** Toutes les lignes de la grille : clé => libellé. */
    public function lignes(): array
    {
        $lignes = [];
        foreach (self::FORMATS as $f => $format) {
            foreach (self::COULEURS as $c => $couleur) {
                foreach (self::FACES as $v => $faces) {
                    $lignes["$f-$c-$v"] = "Repro $format $couleur ".mb_strtolower($faces);
                }
            }
        }
        foreach (self::OPTIONS as $o => $option) {
            $lignes["option-$o"] = $option;
        }

        return $lignes;
    }

    /** @return array<string, int> clé => prix en centimes (0 si non fixé) */
    public function grille(Pians $bar): array
    {
        $prix = TarifRepro::where('pians_id', $bar->id)->pluck('prix_centimes', 'cle');

        return collect($this->lignes())->map(fn ($l, $cle) => (int) ($prix[$cle] ?? 0))->all();
    }

    /**
     * Ce que la caisse affiche : seulement les lignes vendues.
     *
     * @return array<string, array{id: int, prix: int}>
     */
    public function pourLaCaisse(Pians $bar): array
    {
        if (! $bar->repro) {
            return [];
        }

        // Le prix et « en vente » se lisent sur la conso : c'est elle que la caisse débite,
        // et l'écran des consos permet de la modifier ou de la masquer.
        return TarifRepro::where('pians_id', $bar->id)
            ->whereNotNull('produit_id')
            ->with('produit')
            ->get()
            ->filter(fn (TarifRepro $t) => $t->produit?->actif && $t->produit->prix_centimes > 0)
            ->mapWithKeys(fn (TarifRepro $t) => [$t->cle => ['id' => $t->produit_id, 'prix' => $t->produit->prix_centimes]])
            ->all();
    }

    /**
     * Fixe le prix d'une ligne (0 = ne plus la vendre) et met la conso à jour.
     *
     * @throws ReproRefuse
     */
    public function fixerPrix(Pians $bar, Pg $auteur, string $cle, int $centimes): TarifRepro
    {
        if (! $bar->repro) {
            throw new ReproRefuse('Ce pian’s ne vend pas de Repro.');
        }

        $libelle = $this->lignes()[$cle] ?? throw new ReproRefuse('Cette ligne n’existe pas dans la grille.');

        $maximum = (int) Reglages::valeur('caisse.montant_max_centimes');
        if ($centimes < 0 || $centimes > $maximum) {
            throw new ReproRefuse('Prix impossible.');
        }

        $tarif = TarifRepro::firstOrNew(['pians_id' => $bar->id, 'cle' => $cle]);
        $avant = (int) $tarif->prix_centimes;

        $produit = $tarif->produit ?? new Produit(['pians_id' => $bar->id, 'ordre' => array_search($cle, array_keys($this->lignes()), true)]);
        $produit->fill([
            'nom' => $libelle,
            'prix_centimes' => $centimes,
            'degre_dixiemes' => 0,
            'mots_cles' => 'repro photocopie impression',
            'groupe_id' => $produit->groupe_id ?? $this->groupe($bar)->id,
            'actif' => $centimes > 0,
        ]);
        $produit->save();

        $tarif->fill(['prix_centimes' => $centimes, 'produit_id' => $produit->id])->save();

        if ($avant !== $centimes) {
            Historique::noter('repro.prix_fixe', $tarif, ['ligne' => $libelle, 'avant' => $avant, 'apres' => $centimes], $auteur->id);
        }

        return $tarif;
    }

    private function groupe(Pians $bar): GroupeProduits
    {
        return GroupeProduits::firstOrCreate(
            ['pians_id' => $bar->id, 'parent_id' => null, 'nom' => self::GROUPE],
            ['ordre' => (int) GroupeProduits::where('pians_id', $bar->id)->max('ordre') + 1],
        );
    }
}
