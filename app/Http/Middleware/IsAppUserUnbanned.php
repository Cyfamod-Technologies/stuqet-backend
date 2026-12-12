<?php

namespace App\Http\Middleware;

use Closure;

class IsAppUserUnbanned
{
    public function handle($request, Closure $next)
    {
        $user = auth()->user();
        abort_unless($user, 401, 'Unauthenticated.');
        if ($user->banned == 1) {
            $user->tokens()->where('id', $user->currentAccessToken()?->id ?? 0)->delete();

            return response()->json([
                'result' => false,
                'status' => 'banned',
                'message' => translate('user is banned')
            ]);
        }
        return $next($request);
    }
}
