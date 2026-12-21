<?php

namespace App\Http\Middleware;

use App\Models\Shop;
use App\Models\SellerPlatformVerification;
use App\Services\SellerPlatformVerification as Platforms;
use App\Support\SellerShopContext;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

class ResolveSellerShop
{
    public function handle(Request $request, Closure $next)
    {
        $context = app(SellerShopContext::class);
        $context->clear();
        try {
            if (!$request->bearerToken() || !($request->is('api/v2/seller/*') || $request->is('api/v2/auth/user'))) return $next($request);
            $user = $request->user('sanctum');
            $token = $user?->currentAccessToken();
            if (!$user || $user->user_type !== 'seller' || !($token instanceof PersonalAccessToken)) return $next($request);
            $abilities = collect($token->abilities ?? []);
            if ($abilities->contains(fn ($a) => str_starts_with($a, 'seller:onboarding:'))) return $next($request);
            $platformAbility = $abilities->first(fn ($a) => str_starts_with($a, 'seller:platform:'));
            if ($platformAbility) {
                $platform = substr($platformAbility, strlen('seller:platform:'));
                abort_unless(isset(Platforms::CATEGORIES[$platform]), 403);
                $shopAbility = $abilities->first(fn ($a) => str_starts_with($a, 'seller:shop:'));
                $shop = Shop::withoutGlobalScopes()->where('user_id', $user->id)->where('business_category', Platforms::CATEGORIES[$platform])->find($shopAbility ? substr($shopAbility, strlen('seller:shop:')) : 0);
                abort_unless($shop && !$user->banned && ($shop->registration_approval === null || (int) $shop->registration_approval === 1), 403, 'The selected shop is unavailable.');
                $primary = Shop::withoutGlobalScopes()->where('user_id', $user->id)->orderBy('id')->first();
                if ($shop->id !== $primary?->id) {
                    abort_unless(SellerPlatformVerification::where('user_id', $user->id)->where('platform', $platform)->where('email', strtolower(trim($user->email ?? '')))->where('shop_id', $shop->id)->whereNotNull('activated_at')->exists(), 403, 'Complete platform onboarding first.');
                }
            } else {
                // Existing wildcard sessions retain their original shop. Request parameters cannot select another.
                abort_unless($abilities->contains('*'), 403);
                $shop = Shop::withoutGlobalScopes()->where('user_id', $user->id)->orderBy('id')->first();
            }
            if (!\Illuminate\Support\Facades\Schema::hasColumn('orders', 'shop_id')) return $next($request);
            if ($shop) { $context->shopId = $shop->id; $context->category = $shop->business_category; $user->unsetRelation('shop'); }
            return $next($request);
        } finally {
            $context->clear();
        }
    }
}
