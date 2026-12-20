<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Documentation de l'API et routes de diagnostic : fermées en production
 * (config bookyourcoach.internal_tools_enabled). On répond 404, comme pour une
 * route qui n'existe pas.
 */
class EnsureInternalToolsEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('bookyourcoach.internal_tools_enabled', false)) {
            abort(404);
        }

        return $next($request);
    }
}
