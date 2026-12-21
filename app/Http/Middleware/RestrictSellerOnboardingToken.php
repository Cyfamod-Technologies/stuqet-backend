<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

/** A verified account awaiting a destination shop cannot access either seller dashboard. */
class RestrictSellerOnboardingToken
{
    public function handle(Request $request, Closure $next)
    {
        if (!$request->bearerToken()) return $next($request);
        $user = $request->user('sanctum');
        $token = $user?->currentAccessToken();
        if ($token instanceof PersonalAccessToken && collect($token->abilities ?? [])->contains(fn ($ability) => str_starts_with($ability, 'seller:onboarding:'))) {
            abort_unless($user->user_type === 'seller' && !$user->banned, 403);
            $allowed = $request->isMethod('GET') && in_array($request->path(), ['api/v2/auth/user', 'api/v2/auth/logout', 'api/v2/seller/platform/onboarding-status'], true);
            $allowed = $allowed || ($request->isMethod('POST') && $request->path() === 'api/v2/seller/platform/onboarding-complete');
            if (!$allowed) return response()->json(['result' => false, 'code' => 'platform_onboarding_required', 'message' => 'Complete separate shop onboarding before accessing vendor features.'], 403);
            app(\App\Services\SellerPlatformVerification::class)->status($user);
        }
        return $next($request);
    }
}
