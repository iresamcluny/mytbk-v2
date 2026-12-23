<?php

namespace App\Http\Controllers;

use App\Domaines\Biaude\ApparenceBiaude;
use App\Domaines\Biaude\ApparenceRefusee;
use App\Domaines\Biaude\Apparences;
use App\Domaines\Biaude\OptionsBiaude;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Les apparences enregistrées de « Ma biaude en 3D » (JSON, appelé par
 * resources/js/biaude). Droit « voir-qveur » vérifié dans la route ; ici, une
 * apparence n'est vue et touchée que par son propriétaire (404 sinon).
 */
class ApparenceBiaudeController extends Controller
{
    public function index(Apparences $apparences): JsonResponse
    {
        return response()->json($apparences->lister(Auth::user())->map(fn (ApparenceBiaude $a) => [
            'id' => $a->id,
            'nom' => $a->nom,
            'date' => $a->updated_at->toIso8601String(),
        ])->all());
    }

    public function show(ApparenceBiaude $apparence, Apparences $apparences): JsonResponse
    {
        $this->verifier($apparence);
        $reglages = $apparence->reglages;
        foreach ($reglages['pieces'] as $piece => $source) {
            // Une pièce « image » devient l'adresse de son fichier.
            if ($source === 'image') {
                $reglages['pieces'][$piece] = route('qveur.biaude.apparences.image', [$apparence, $piece, 'v' => $apparence->updated_at->timestamp]);
            }
        }

        return response()->json(['id' => $apparence->id, 'nom' => $apparence->nom] + $reglages);
    }

    public function store(Request $requete, Apparences $apparences): JsonResponse
    {
        // Les options (listes, valeurs vides) voyagent en JSON à côté des images.
        if (is_string($requete->input('options'))) {
            $requete->merge(['options' => json_decode($requete->input('options'), true) ?? 'illisible']);
        }

        $donnees = $requete->validate([
            'nom' => ['required', 'string', 'max:40'],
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

        try {
            $apparence = $apparences->enregistrer(Auth::user(), $donnees['nom'], [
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
            ], $requete->file('images', []));
        } catch (ApparenceRefusee $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['id' => $apparence->id], 201);
    }

    public function image(ApparenceBiaude $apparence, string $piece, Apparences $apparences): BinaryFileResponse
    {
        $this->verifier($apparence);
        $fichier = Apparences::estUnePiece($piece) ? $apparences->cheminImage($apparence, $piece) : null;
        abort_if($fichier === null, 404);

        return response()->file($fichier[0], [
            'Content-Type' => $fichier[1],
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    public function destroy(ApparenceBiaude $apparence, Apparences $apparences): JsonResponse
    {
        $this->verifier($apparence);
        $apparences->supprimer($apparence);

        return response()->json(['ok' => true]);
    }

    private function verifier(ApparenceBiaude $apparence): void
    {
        abort_unless($apparence->pg_id === Auth::id(), 404);
    }
}
