<?php
namespace App\Services;

use App\Http\Controllers\Api\V2\AuthController;
use App\Models\SellerPlatformVerification as Verification;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Account-email proof for a destination platform, not permission to use its seller dashboard. */
class SellerPlatformVerification
{
    public const CATEGORIES = ['stuqet' => 'product', 'stufood' => 'food'];

    private function key(string $token): string { return 'seller-platform-join:'.hash('sha256', $token); }
    private function latest(int $id, string $platform): string { return 'seller-platform-join:latest:'.$id.':'.$platform; }
    private function email(User $user): string { return strtolower(trim($user->email ?? '')); }

    private function eligible(User $user, bool $destination = true): void
    {
        abort_unless($user->user_type === 'seller' && !$user->banned && $user->shop, 403, 'An active existing seller account is required.');
        abort_if($user->shop->registration_approval !== null && (int) $user->shop->registration_approval === 0, 403, 'Complete the original seller registration first.');
        if (!$destination) return;
        abort_unless(filter_var($this->email($user), FILTER_VALIDATE_EMAIL), 422, 'An account email is required.');
        abort_unless(Schema::hasTable('seller_platform_verifications'), 503, 'Platform onboarding is not configured.');
    }

    public function login(User $user, string $platform)
    {
        $this->eligible($user, false);
        abort_unless(isset(self::CATEGORIES[$platform]), 422);
        if ($user->shop->business_category === self::CATEGORIES[$platform]) return (new AuthController)->loginSuccess($user);
        $this->eligible($user);
        $record = Verification::where('user_id', $user->id)->where('platform', $platform)->where('email', $this->email($user))->first();
        if ($record) return $this->session($user, $platform);
        $limit = 'seller-platform-join:start:'.$user->id.':'.$platform;
        if (RateLimiter::tooManyAttempts($limit, 3)) throw ValidationException::withMessages(['platform' => 'Wait one minute before requesting another platform code.']);
        RateLimiter::hit($limit, 60);
        $token = Str::random(64);
        $state = ['user_id' => $user->id, 'platform' => $platform, 'email' => $this->email($user), 'purpose' => 'platform_join', 'expires_at' => now()->addMinutes(20)->timestamp, 'codes' => []];
        // Reuse registration code generation, hashing, delivery and delivery-failure reporting.
        app(SellerEmailVerification::class)->send($state, 'account', $state['email']);
        Cache::put($this->key($token), $state, 1200);
        Cache::put($this->latest($user->id, $platform), hash('sha256', $token), 1200);
        return response()->json($this->response($token, $state), 202);
    }

    public function handle(string $token, string $platform, string $action, ?string $code = null)
    {
        return Cache::lock($this->key($token).':lock', 15)->block(5, function () use ($token, $platform, $action, $code) {
            $state = Cache::get($this->key($token));
            if (!$state || $state['expires_at'] <= now()->timestamp || $state['platform'] !== $platform || $state['purpose'] !== 'platform_join'
                || Cache::get($this->latest($state['user_id'], $platform)) !== hash('sha256', $token)) $this->invalid();
            $user = User::findOrFail($state['user_id']); $this->eligible($user);
            if (!hash_equals($state['email'], $this->email($user))) $this->invalid();
            if ($action === 'status') return response()->json($this->response($token, $state));
            if ($action === 'resend') {
                if (($state['codes']['account']['sent_at'] ?? 0) > now()->timestamp - 60) throw ValidationException::withMessages(['code' => 'Wait 60 seconds before requesting another code.']);
                app(SellerEmailVerification::class)->send($state, 'account', $state['email']);
                Cache::put($this->key($token), $state, max(1, $state['expires_at'] - now()->timestamp));
                return response()->json($this->response($token, $state));
            }
            $challenge = $state['codes']['account'] ?? null;
            if (!$challenge || $challenge['expires_at'] <= now()->timestamp || $challenge['attempts'] >= 5) $this->invalid();
            $state['codes']['account']['attempts']++;
            Cache::put($this->key($token), $state, max(1, $state['expires_at'] - now()->timestamp));
            if (!Hash::check($code ?? '', $challenge['hash'])) $this->invalid();
            $response = DB::transaction(function () use ($state) {
                $user = User::lockForUpdate()->findOrFail($state['user_id']); $this->eligible($user);
                if (!hash_equals($state['email'], $this->email($user))) $this->invalid();
                Verification::updateOrCreate(['user_id' => $user->id, 'platform' => $state['platform']], ['email' => $state['email'], 'verified_at' => now()]);
                return $this->session($user, $state['platform']);
            });
            Cache::forget($this->key($token));
            Cache::forget($this->latest($user->id, $platform));
            return $response;
        });
    }

    private function session(User $user, string $platform)
    {
        $token = $user->createToken('Seller '.$platform.' onboarding', ['seller:onboarding:'.$platform], now()->addHour())->plainTextToken;
        return (new AuthController)->loginSuccess($user, $token, null, ['platform' => $platform, 'onboarding_required' => true, 'code' => 'platform_onboarding_required', 'expires_at' => now()->addHour()->toISOString()]);
    }

    public function status(User $user): array
    {
        $this->eligible($user);
        $token = $user->currentAccessToken();
        $ability = collect($token?->abilities ?? [])->first(fn ($ability) => str_starts_with($ability, 'seller:onboarding:'));
        abort_unless($ability, 403, 'Use a platform onboarding session.');
        $platform = substr($ability, strlen('seller:onboarding:'));
        $verified = Verification::where('user_id', $user->id)->where('platform', $platform)->where('email', $this->email($user))->exists();
        abort_unless($verified, 403, 'Platform email verification is required.');
        return ['result' => true, 'platform' => $platform, 'onboarding_required' => true, 'business_category' => self::CATEGORIES[$platform], 'existing_shop_category' => $user->shop->business_category];
    }

    private function response(string $token, array $state): array
    {
        return ['result' => true, 'code' => 'platform_verification_required', 'message' => 'You already have an account. Verify your email to continue on '.$state['platform'].'.', 'platform' => $state['platform'], 'verification_token' => $token,
            'emails' => [['purpose' => 'account', 'email' => $state['email'], 'verified' => false]], 'delivery_failed' => (bool) ($state['codes']['account']['delivery_failed'] ?? false)];
    }
    private function invalid(): never { throw ValidationException::withMessages(['code' => 'The platform code is invalid, expired or has too many attempts. Request a new code.']); }
}
