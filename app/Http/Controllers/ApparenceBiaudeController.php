<?php

namespace App\Http\Controllers;

use App\Domaines\Biaude\ApparenceBiaude;
use App\Domaines\Biaude\ApparenceRefusee;
use App\Domaines\Biaude\Apparences;
use App\Http\Controllers\Concerns\LitUneBiaude;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Les apparences enregistrées de « Ma Biaude » (JSON, appelé par
 * resources/js/biaude). Droit « voir-qveur » vérifié dans la route ; ici, une
 * apparence n'est vue et touchée que par son propriétaire (404 sinon).
 */
class ApparenceBiaudeController extends Controller
{
    use LitUneBiaude;

    public function index(Apparences $apparences): JsonResponse
    {
        return response()->json($apparences->lister(Auth::user())->map(fn (ApparenceBiaude $a) => [
            'id' => $a->id,
            'nom' => $a->nom,
            'date' => $a->updated_at->toIso8601String(),
        ])->all());
    }

    public function show(ApparenceBiaude $apparence): JsonResponse
    {
        $this->verifier($apparence);

        return response()->json(['id' => $apparence->id, 'nom' => $apparence->nom] + $this->pourLaPage(
            $apparence,
            fn (string $piece) => route('qveur.biaude.apparences.image', [$apparence, $piece, 'v' => $apparence->updated_at->timestamp]),
        ));
    }

    public function store(Request $requete, Apparences $apparences): JsonResponse
    {
        ['nom' => $nom] = $requete->validate(['nom' => ['required', 'string', 'max:40']]);
        $reglages = $this->lireLesReglages($requete);

        try {
            $apparence = $apparences->enregistrer(Auth::user(), $nom, $reglages, $requete->file('images', []));
        } catch (ApparenceRefusee $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['id' => $apparence->id], 201);
    }

    public function image(ApparenceBiaude $apparence, string $piece): BinaryFileResponse
    {
        $this->verifier($apparence);

        return $this->servirLImage($apparence, $piece);
    }

    public function destroy(ApparenceBiaude $apparence, Apparences $apparences): JsonResponse
    {
        $this->verifier($apparence);
        $apparences->supprimer($apparence);

        return response()->json(['ok' => true]);
    }

    private function verifier(ApparenceBiaude $apparence): void
    {
        abort_unless($apparence->pg_id === Auth::id() && $apparence->genre === Apparences::GENRE_APPARENCE, 404);
    }
}
