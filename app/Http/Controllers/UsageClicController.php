<?php

namespace App\Http\Controllers;

use App\Domaines\Usage\Usage;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Reçoit les clics (clés `data-stat`) envoyés par resources/js/usage.js. Anonyme : la réponse est toujours vide. */
class UsageClicController extends Controller
{
    public function __invoke(Request $request, Usage $usage): Response
    {
        $cles = $request->input('cles', []);
        if (is_string($cles)) {
            $cles = explode(',', $cles);
        }
        foreach (array_slice(is_array($cles) ? $cles : [], 0, 20) as $cle) {
            if (is_string($cle)) {
                $usage->compter(Usage::CLIC, $cle);
            }
        }

        return response()->noContent();
    }
}
