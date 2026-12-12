<?php

namespace Database\Seeders;

use App\Domaines\Caisse\GroupeProduits;
use App\Domaines\Caisse\Produit;
use App\Domaines\Pians\Pians;
use Illuminate\Database\Seeder;

/**
 * Consos de démonstration pour le bb, le foy's et le zapointe (§ 5 bis).
 * Noms, prix et couleurs inventés : rien ne vient de la vraie base.
 */
class ProduitsSeeder extends Seeder
{
    /** @param array<string, Pians> $pians */
    public function run(array $pians): void
    {
        // [groupe, sous-groupe, nom, prix en centimes, degré en dixièmes, volume cl, couleur, touche, favori]
        $this->creer($pians['bb'], [
            ['Bières', 'Blondes', 'Blonde pression', 250, 50, 25, '#f5b400', 'F1', true],
            ['Bières', 'Blondes', 'Blonde pinte', 450, 50, 50, '#f5b400', 'F2', true],
            ['Bières', 'Blanches', 'Blanche pression', 280, 48, 25, '#f2e6c9', 'F3', true],
            ['Bières', 'Ambrées', 'Ambrée pression', 300, 62, 25, '#c0601a', 'F4', false],
            ['Bières', 'Brunes', 'Brune bouteille', 320, 70, 33, '#5a2e12', null, false],
            ['Bières', 'Triples', 'Triple bouteille', 380, 85, 33, '#d9a21b', 'F5', false],
            ['Bières', 'IPA', 'IPA bouteille', 380, 65, 33, '#8db600', null, false],
            ['Bières', 'Fruitées', 'Fruits rouges', 300, 45, 25, '#c2185b', 'F6', false],
            ['Bières', 'Sans alcool', 'Blonde sans alcool', 250, 0, 33, '#7cb342', null, false],
            ['Softs', null, 'Cola', 150, 0, 33, '#b71c1c', 'F7', true],
            ['Softs', null, 'Limonade', 150, 0, 33, '#4fc3f7', 'F8', false],
            ['Softs', null, 'Jus d’orange', 150, 0, 25, '#ff9800', null, false],
            ['Softs', null, 'Eau pétillante', 100, 0, 50, '#90caf9', null, false],
            ['Snacks', null, 'Chips', 100, 0, null, '#fdd835', 'F9', false],
            ['Snacks', null, 'Cacahuètes', 100, 0, null, '#a1887f', null, false],
            ['Snacks', null, 'Croque', 250, 0, null, '#ffcc80', 'F10', false],
        ]);

        $this->creer($pians["foy's"], [
            ['Bières', null, 'Pression du moment', 250, 55, 25, '#ffb300', 'F1', true],
            ['Bières', null, 'Pinte du moment', 450, 55, 50, '#ffb300', 'F2', true],
            ['Bières', null, 'Pression blanche', 250, 50, 25, '#fff176', null, false],
            ['Bières', null, 'Pinte blanche', 450, 50, 50, '#fff176', null, false],
            ['Bières', null, 'Pression triple', 300, 80, 25, '#e65100', null, false],
            ['Bières', null, 'Pinte triple', 550, 80, 50, '#e65100', null, false],
            ['Bières', null, 'Pinte de cidre', 500, 45, 50, '#d4e157', null, false],
            ['Softs', null, 'Limonade pression', 150, 0, 25, '#fff59d', null, false],
            ['Softs', null, 'Limonade pinte', 250, 0, 50, '#fff59d', null, false],
            ['Bières', null, 'Cidre', 280, 45, 25, '#d4e157', 'F3', false],
            ['Softs', null, 'Cola', 150, 0, 33, '#b71c1c', 'F4', true],
            ['Softs', null, 'Thé glacé', 150, 0, 33, '#8d6e63', null, false],
            ['Chaud', null, 'Café', 50, 0, null, '#6d4c41', 'F5', true],
            ['Chaud', null, 'Chocolat chaud', 80, 0, null, '#795548', null, false],
        ]);

        $this->creer($pians['zapointe'], [
            ['Boissons', null, 'Canette 33 cl', 80, 0, 33, '#e53935', 'F1', true],
            ['Boissons', null, 'Grande bouteille', 150, 0, 150, '#1e88e5', null, false],
            ['Énergisants', null, 'Énergisant', 150, 0, 25, '#43a047', 'F2', true],
            ['Barres & chocolat', null, 'Barre chocolatée', 80, 0, null, '#6d4c41', 'F3', true],
            ['Biscuits', null, 'Paquet de biscuits', 120, 0, null, '#ffb74d', null, false],
            ['Glaces', null, 'Glace', 150, 0, null, '#f48fb1', null, false],
            ['Salé', null, 'Chips', 80, 0, null, '#fdd835', 'F4', false],
            ['Repro', null, 'Impression A4 N&B', 10, 0, null, '#9e9e9e', 'F5', false],
            ['Repro', null, 'Impression A4 couleur', 30, 0, null, '#7e57c2', null, false],
        ]);
    }

    /** @param list<array{0: string, 1: ?string, 2: string, 3: int, 4: int, 5: ?int, 6: string, 7: ?string, 8: bool}> $consos */
    private function creer(Pians $bar, array $consos): void
    {
        $groupes = [];

        foreach ($consos as $ordre => [$groupe, $sousGroupe, $nom, $prix, $degre, $volume, $couleur, $touche, $favori]) {
            $groupes[$groupe] ??= GroupeProduits::create(['pians_id' => $bar->id, 'nom' => $groupe, 'ordre' => count($groupes)]);
            $groupeId = $groupes[$groupe]->id;

            if ($sousGroupe) {
                $cle = $groupe.'/'.$sousGroupe;
                $groupes[$cle] ??= GroupeProduits::create(['pians_id' => $bar->id, 'parent_id' => $groupeId, 'nom' => $sousGroupe, 'ordre' => $ordre]);
                $groupeId = $groupes[$cle]->id;
            }

            Produit::create([
                'pians_id' => $bar->id,
                'groupe_id' => $groupeId,
                'nom' => $nom,
                'prix_centimes' => $prix,
                'degre_dixiemes' => $degre,
                'volume_cl' => $volume,
                'couleur' => $couleur,
                'touche' => $touche,
                'favori' => $favori,
                'ordre' => $ordre,
            ]);
        }
    }
}
