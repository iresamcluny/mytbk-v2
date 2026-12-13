<?php

namespace App\Http\Middleware;

use App\Domaines\Reglages\Modules;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `module:amphis` sur une route : la page n'existe plus (404) si ce module
 * est éteint dans les réglages (`modules.amphis`).
 */
class ModuleActif
{
    public function handle(Request $request, Closure $next, string $module): Response
    {
        abort_unless(Modules::actif($module), 404);

        return $next($request);
    }
}
