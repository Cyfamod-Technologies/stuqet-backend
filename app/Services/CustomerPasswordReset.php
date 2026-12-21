<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\AppEmailVerificationNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class CustomerPasswordReset
{
    private function key(string $email, string $role): string
    {
        return 'customer-password-reset:'.$role.':'.hash('sha256', strtolower(trim($email)));
    }

    public function send(string $email, string $role = 'customer'): void
    {
        $email = strtolower(trim($email));
        $key = $this->key($email, $role);
        if (RateLimiter::tooManyAttempts($key.':send', 1)) {
            throw ValidationException::withMessages(['email_or_phone' => 'Please wait one minute before requesting another code.']);
        }
        RateLimiter::hit($key.':send', 60);
        $user = User::where('email', $email)->where('user_type', $role)->where('banned', 0)->first();
        if (!$user) {
            return;
        }

        $code = (string) random_int(100000, 999999);
        // Password recovery must not replace an account's registration code.
        $user->notify(new AppEmailVerificationNotification($code, 'password_reset'));
        Cache::put($key, ['user_id' => $user->id, 'hash' => Hash::make($code)], now()->addMinutes(10));
        RateLimiter::clear($key.':attempts');
    }

    public function reset(string $email, string $code, string $password, string $role = 'customer'): void
    {
        $email = strtolower(trim($email));
        $key = $this->key($email, $role);
        Cache::lock($key.':lock', 10)->block(5, function () use ($email, $code, $password, $key, $role) {
            $challenge = Cache::get($key);
            if (!$challenge || RateLimiter::tooManyAttempts($key.':attempts', 5)) {
                throw ValidationException::withMessages(['verification_code' => 'The reset code is invalid or expired. Request a new code.']);
            }
            RateLimiter::hit($key.':attempts', 600);
            if (!Hash::check($code, $challenge['hash'])) {
                throw ValidationException::withMessages(['verification_code' => 'The reset code is invalid or expired. Request a new code.']);
            }
            $user = User::whereKey($challenge['user_id'])->where('email', $email)
                ->where('user_type', $role)->where('banned', 0)->first();
            if (!$user) {
                throw ValidationException::withMessages(['verification_code' => 'The reset code is invalid or expired.']);
            }
            $user->password = Hash::make($password);
            $user->save();
            $user->tokens()->delete();
            Cache::forget($key);
        });
    }
}
