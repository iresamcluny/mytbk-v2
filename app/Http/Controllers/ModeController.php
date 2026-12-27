<?php

namespace App\Http\Controllers;

use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\ModeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Bascule mode PG / mode service (§ 2.2). */
class ModeController extends Controller
{
    public function service(Request $request, ModeService $mode): RedirectResponse
    {
        $appartenance = MembreRole::where('pg_id', $request->user()->id)->findOrFail($request->integer('membre_role_id'));
        abort_unless($appartenance->donneUnModeService(), 403);
        $mode->activer($request->user(), $appartenance);

        return redirect()->route('service.tableau');
    }

    public function pg(ModeService $mode): RedirectResponse
    {
        $mode->quitter();

        return redirect()->route('accueil');
    }
}
