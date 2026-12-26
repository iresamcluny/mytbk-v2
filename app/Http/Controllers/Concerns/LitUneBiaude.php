<?php

namespace App\Http\Controllers\Concerns;

use App\Domaines\Biaude\ApparenceBiaude;
use App\Domaines\Biaude\Apparences;
use App\Domaines\Biaude\OptionsBiaude;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Lire la biaude envoyée par la page (réglages et images), la lui rendre, et
 * servir ses images. Commun aux apparences enregistrées et aux biaudes montrées.
 */
trait LitUneBiaude
{
    /** Les réglages contrôlés et rangés, sans rien d'autre que ce qu'on connaît. */
    private function lireLesReglages(Request $requete): array
    {
        // Les options (listes, valeurs vides) voyagent en JSON à côté des images.
        if (is_string($requete->input('options'))) {
            $requete->merge(['options' => json_decode($requete->input('options'), true) ?? 'illisible']);
        }

        $donnees = $requete->validate([
            'moutarde' => ['required', 'array'],
            'moutarde.buque' => ['nullable', 'string', 'max:30'],
            'moutarde.fams' => ['nullable', 'string', 'max:12'],
            'moutarde.policeBuque' => ['required', 'string', 'max:60'],
            'moutarde.policeFams' => ['required', 'string', 'max:60'],
            'moutarde.tailleBuque' => ['required', 'integer', 'between:40,130'],
            'moutarde.tailleFams' => ['required', 'integer', 'between:40,130'],
            'cadrage' => ['required', Rule::in(Apparences::CADRAGES)],
            'pieces' => ['nullable', 'array'],
            'pieces.*' => ['nullable', Rule::in([Apparences::EXEMPLE, 'image'])],
            'images' => ['nullable', 'array'],
            'images.*' => ['file'],
            ...OptionsBiaude::regles(),
        ]);

        return [
            'moutarde' => [
                'buque' => (string) ($donnees['moutarde']['buque'] ?? ''),
                'fams' => (string) ($donnees['moutarde']['fams'] ?? ''),
                'policeBuque' => $donnees['moutarde']['policeBuque'],
                'policeFams' => $donnees['moutarde']['policeFams'],
                'tailleBuque' => (int) $donnees['moutarde']['tailleBuque'],
                'tailleFams' => (int) $donnees['moutarde']['tailleFams'],
            ],
            'cadrage' => $donnees['cadrage'],
            'pieces' => collect(Apparences::PIECES)->mapWithKeys(fn ($p) => [$p => null])
                ->merge($donnees['pieces'] ?? [])
                ->filter(fn ($source, string $piece) => Apparences::estUnePiece($piece))
                ->all(),
            'options' => OptionsBiaude::ranger($donnees['options'] ?? null),
        ];
    }

    /**
     * Les réglages pour la page : une pièce « image » devient l'adresse de son fichier.
     *
     * @param  callable(string): string  $adresse
     */
    private function pourLaPage(ApparenceBiaude $apparence, callable $adresse): array
    {
        $reglages = $apparence->reglages;
        foreach ($reglages['pieces'] as $piece => $source) {
            if ($source === 'image') {
                $reglages['pieces'][$piece] = $adresse($piece);
            }
        }

        return $reglages;
    }

    private function servirLImage(ApparenceBiaude $apparence, string $piece): BinaryFileResponse
    {
        $fichier = Apparences::estUnePiece($piece) ? app(Apparences::class)->cheminImage($apparence, $piece) : null;
        abort_if($fichier === null, 404);

        return response()->file($fichier[0], [
            'Content-Type' => $fichier[1],
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }
}
