<?php

namespace App\Http\Controllers;

use App\Domaines\Biaude\ApparenceBiaude;
use App\Domaines\Biaude\ApparenceRefusee;
use App\Domaines\Biaude\Apparences;
use App\Domaines\Biaude\PartageBiaude;
use App\Domaines\Biaude\PartagesBiaude;
use App\Domaines\Rechargement\CodeQr;
use App\Domaines\Reglages\Modules;
use App\Http\Controllers\Concerns\LitUneBiaude;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Montrer sa biaude (JSON, appelé par resources/js/biaude) : créer et retirer
 * un lien, partager au Zagrisoscope, et lire la copie montrée. Le droit
 * « voir-qveur » est vérifié dans la route ; les règles sont dans PartagesBiaude.
 */
class PartageBiaudeController extends Controller
{
    use LitUneBiaude;

    public function __construct(private PartagesBiaude $partages) {}

    public function liens(): JsonResponse
    {
        return response()->json($this->partages->liens(Auth::user())->map(fn (ApparenceBiaude $lien) => [
            'id' => $lien->id,
            'adresse' => route('qveur.biaude.vue', $lien->jeton),
            'date' => $lien->created_at->toIso8601String(),
        ])->all());
    }

    public function creerUnLien(Request $requete): JsonResponse
    {
        $reglages = $this->lireLesReglages($requete);
        try {
            $copie = $this->partages->creerUnLien(Auth::user(), $reglages, $requete->file('images', []));
        } catch (ApparenceRefusee $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        $adresse = route('qveur.biaude.vue', $copie->jeton);

        return response()->json(['adresse' => $adresse, 'qr' => CodeQr::points($adresse)], 201);
    }

    public function supprimerLeLien(ApparenceBiaude $apparence, Apparences $apparences): JsonResponse
    {
        abort_unless($apparence->pg_id === Auth::id() && $apparence->genre === Apparences::GENRE_LIEN, 404);
        $apparences->supprimer($apparence);

        return response()->json(['ok' => true]);
    }

    public function partager(Request $requete): JsonResponse
    {
        $choix = $requete->validate(['accord' => ['required', 'boolean'], 'inspirer' => ['required', 'boolean']]);
        $reglages = $this->lireLesReglages($requete);
        try {
            $this->partages->partager(Auth::user(), $reglages, $requete->file('images', []), (bool) $choix['accord'], (bool) $choix['inspirer']);
        } catch (ApparenceRefusee $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['ok' => true], 201);
    }

    public function retirer(): JsonResponse
    {
        $partage = $this->partages->partageDe(Auth::user());
        abort_if($partage === null, 404);
        $this->partages->retirer($partage, Auth::user());

        return response()->json(['ok' => true]);
    }

    public function show(string $jeton): JsonResponse
    {
        $copie = $this->copie($jeton);

        return response()->json($this->pourLaPage(
            $copie,
            fn (string $piece) => route('qveur.biaude.partages.image', [$jeton, $piece, 'v' => $copie->updated_at->timestamp]),
        ));
    }

    public function image(string $jeton, string $piece): BinaryFileResponse
    {
        return $this->servirLImage($this->copie($jeton), $piece);
    }

    public function inspiration(PartageBiaude $partage): JsonResponse
    {
        $inspiration = $this->partages->inspiration($partage);
        abort_if($inspiration === null, 404);

        return response()->json($inspiration);
    }

    /** Une biaude du Zagrisoscope n'est plus servie si le module est éteint. */
    private function copie(string $jeton): ApparenceBiaude
    {
        $copie = $this->partages->trouver($jeton);
        abort_if($copie === null || ($copie->genre === Apparences::GENRE_ZAGRISOSCOPE && ! Modules::actif(Modules::ZAGRISOSCOPE)), 404);

        return $copie;
    }
}
