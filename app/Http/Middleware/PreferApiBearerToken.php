<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** An explicit API token must not authenticate as an unrelated browser session. */
class PreferApiBearerToken
{
    public function handle(Request $request, Closure $next)
    {
        if (!$request->bearerToken()) return $next($request);

        $guards = config('sanctum.guard');
        $stateful = config('sanctum.stateful');
        $defaultGuard = Auth::getDefaultDriver();
        config(['sanctum.guard' => [], 'sanctum.stateful' => []]);
        Auth::forgetGuards();
        Auth::shouldUse('sanctum');

        try {
            return $next($request);
        } finally {
            // Restore process-level state for subsequent cookie-only requests.
            config(['sanctum.guard' => $guards, 'sanctum.stateful' => $stateful]);
            Auth::forgetGuards();
            Auth::shouldUse($defaultGuard);
        }
    }
}
