<?php

namespace App\Services;

use App\Http\Controllers\Api\V2\AuthController;
use App\Models\User;
use App\Notifications\SellerRegistrationCode;
use App\Rules\SchoolEmail;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SellerEmailVerification
{
    public static function info(User $user): array
    {
        return json_decode($user->shop?->business_info ?? '{}', true) ?: [];
    }

    public static function required(User $user): bool
    {
        $info = self::info($user);
        return !empty($info['registration_email_verification_required'])
            && (!$user->email_verified_at || ($user->shop->student_status === 'student' && !$user->school_email_verified_at));
    }

    private function key(string $token): string
    {
        return 'seller-registration:'.hash('sha256', $token);
    }

    public function start(User $user): array
    {
        $limitKey = 'seller-registration-start:'.$user->id;
        if (RateLimiter::tooManyAttempts($limitKey, 3)) {
            throw ValidationException::withMessages(['email' => 'Please wait a minute before requesting more verification emails.']);
        }
        RateLimiter::hit($limitKey, 60);
        $token = Str::random(64);
        $state = ['user_id' => $user->id, 'expires_at' => now()->addMinutes(20)->timestamp, 'codes' => []];
        foreach ($this->targets($user) as $purpose => $email) {
            if (!$this->verified($user, $purpose)) $this->send($state, $purpose, $email);
        }
        Cache::put($this->key($token), $state, 1200);
        return $this->response($user, $token, $state);
    }

    public function handle(string $token, string $action, ?string $purpose = null, ?string $code = null)
    {
        return Cache::lock($this->key($token).':lock', 15)->block(5, function () use ($token, $action, $purpose, $code) {
            $state = Cache::get($this->key($token));
            if (!$state || $state['expires_at'] <= now()->timestamp) {
                throw ValidationException::withMessages(['verification_token' => 'Verification expired. Log in to request new codes.']);
            }
            $user = User::findOrFail($state['user_id']);
            if ($user->banned || !$user->shop || $user->user_type !== 'seller') abort(403);
            if ($action === 'status') return $this->response($user, $token, $state);
            $email = $this->targets($user)[$purpose] ?? null;
            if (!$email) throw ValidationException::withMessages(['purpose' => 'This email is not required for your account.']);
            if (!$this->verified($user, $purpose)) {
                if ($action === 'resend') {
                    if (($state['codes'][$purpose]['sent_at'] ?? 0) > now()->timestamp - 60) {
                        throw ValidationException::withMessages(['code' => 'Wait 60 seconds before requesting another code.']);
                    }
                    $this->send($state, $purpose, $email);
                } else {
                    $challenge = $state['codes'][$purpose] ?? null;
                    if (!$challenge || $challenge['expires_at'] <= now()->timestamp || $challenge['attempts'] >= 5) {
                        throw ValidationException::withMessages(['code' => 'This code expired or has too many attempts. Request a new code.']);
                    }
                    $state['codes'][$purpose]['attempts']++;
                    Cache::put($this->key($token), $state, max(1, $state['expires_at'] - now()->timestamp));
                    if (!hash_equals($challenge['email'], strtolower($email)) || !Hash::check($code ?? '', $challenge['hash'])) {
                        throw ValidationException::withMessages(['code' => 'The verification code is incorrect.']);
                    }
                    if ($purpose === 'school' && !(new SchoolEmail($user->shop->school_id))->passes('school_email', $email)) {
                        throw ValidationException::withMessages(['code' => 'Your school email domain is no longer approved. Contact support.']);
                    }
                    DB::transaction(function () use ($user, $purpose) {
                        $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
                        $shop = $locked->shop()->lockForUpdate()->firstOrFail();
                        $info = json_decode($shop->business_info ?? '{}', true) ?: [];
                        if ($purpose === 'account') {
                            $locked->email_verified_at = now();
                            $locked->save();
                        } else {
                            $locked->school_email_verified_at = now();
                            $locked->save();
                            $info['school_email_verified_at'] = now()->toIso8601String();
                            $shop->business_info = json_encode($info);
                            $shop->save();
                        }
                    });
                    unset($state['codes'][$purpose]);
                    $user = $user->fresh();
                }
            }
            if (!self::required($user)) {
                // Email registration approval is separate from business verification_status.
                DB::transaction(function () use ($user) {
                    $shop = $user->shop()->lockForUpdate()->firstOrFail();
                    $shop->registration_approval = 1;
                    $shop->save();
                });
                Cache::forget($this->key($token));
                return (new AuthController)->loginSuccess($user);
            }
            Cache::put($this->key($token), $state, max(1, $state['expires_at'] - now()->timestamp));
            return $this->response($user, $token, $state);
        });
    }

    private function targets(User $user): array
    {
        $targets = ['account' => $user->email];
        if ($user->shop->student_status === 'student') $targets['school'] = $user->school_email;
        return array_filter($targets);
    }

    private function verified(User $user, string $purpose): bool
    {
        return $purpose === 'account' ? (bool) $user->email_verified_at : (bool) $user->school_email_verified_at;
    }

    public function send(array &$state, string $purpose, string $email): void
    {
        do {
            $code = (string) random_int(100000, 999999);
            $duplicate = false;
            foreach ($state['codes'] as $existing) {
                if (Hash::check($code, $existing['hash'])) $duplicate = true;
            }
        } while ($duplicate);
        $state['codes'][$purpose] = ['email' => strtolower($email), 'delivery_failed' => false, 'hash' => Hash::make($code), 'expires_at' => now()->addMinutes(10)->timestamp, 'attempts' => 0, 'sent_at' => now()->timestamp];
        try {
            Notification::route('mail', $email)->notify(new SellerRegistrationCode($code, $purpose));
        } catch (\Throwable $error) {
            report($error);
            $state['codes'][$purpose]['delivery_failed'] = true;
        }
    }

    private function response(User $user, string $token, array $state): array
    {
        $emails = [];
        foreach ($this->targets($user) as $purpose => $email) {
            $emails[] = ['purpose' => $purpose, 'email' => $email, 'verified' => $this->verified($user, $purpose), 'expires_at' => $state['codes'][$purpose]['expires_at'] ?? null, 'resend_available_at' => isset($state['codes'][$purpose]['sent_at']) ? $state['codes'][$purpose]['sent_at'] + 60 : null];
        }
        return ['result' => true, 'code' => 'verification_required', 'verification_token' => $token, 'emails' => $emails, 'delivery_failed' => in_array(true, array_column($state['codes'], 'delivery_failed'), true)];
    }
}
