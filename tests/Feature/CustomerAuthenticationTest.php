<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\AppEmailVerificationNotification;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CustomerAuthenticationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'customer_auth_test', 'database.connections.customer_auth_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''], 'app.system_key' => 'test-key']);
        Cache::flush();
        Notification::fake();
        $this->withHeader('System-Key', 'test-key');
        Schema::create('users', function (Blueprint $table) {
            $table->id(); $table->string('name'); $table->string('email')->nullable()->unique(); $table->string('phone')->nullable();
            $table->string('password'); $table->string('user_type')->default('customer'); $table->boolean('banned')->default(false);
            $table->timestamp('email_verified_at')->nullable(); $table->string('verification_code')->nullable();
            $table->string('avatar')->nullable(); $table->integer('avatar_original')->nullable(); $table->timestamps();
        });
        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id(); $table->morphs('tokenable'); $table->string('name'); $table->string('token', 64);
            $table->text('abilities')->nullable(); $table->timestamp('last_used_at')->nullable(); $table->timestamp('expires_at')->nullable(); $table->timestamps();
        });
        Schema::create('uploads', function (Blueprint $table) { $table->id(); $table->softDeletes(); });
        foreach (['translations', 'app_translations'] as $name) Schema::create($name, function (Blueprint $table) {
            $table->id(); $table->string('lang'); $table->string('lang_key'); $table->text('lang_value'); $table->timestamps();
        });
        Cache::put('business_settings', collect([(object) ['type' => 'email_verification', 'value' => 1]]));
    }

    private function signup(array $overrides = [])
    {
        return $this->postJson('/api/v2/auth/signup', array_merge([
            'name' => 'Customer', 'email_or_phone' => 'customer@example.com', 'register_by' => 'email',
            'phone' => '+2348031230142', 'password' => 'Original123!', 'password_confirmation' => 'Original123!',
        ], $overrides));
    }

    public function test_signup_verify_login_profile_and_logout(): void
    {
        $signup = $this->signup()->assertOk()->assertJsonPath('user.email_verified', false)->assertJsonPath('user.type', 'customer');
        $user = User::first();
        $this->assertSame('+2348031230142', $user->phone);
        $this->assertSame(1, $user->tokens()->count());
        Notification::assertSentTo($user, AppEmailVerificationNotification::class);
        $token = $signup->json('access_token');
        $this->withToken($token)->postJson('/api/v2/auth/confirm_code', ['verification_code' => '000000'])->assertJsonPath('result', false);
        $this->withToken($token)->postJson('/api/v2/auth/confirm_code', ['verification_code' => $user->verification_code])->assertJsonPath('result', true);
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->withToken($token)->getJson('/api/v2/auth/user')->assertOk()->assertJsonMissingPath('verification_code');
        $this->withToken($token)->getJson('/api/v2/auth/logout')->assertJsonPath('result', true);
        $this->withToken($token)->getJson('/api/v2/auth/user')->assertUnauthorized();
        $this->postJson('/api/v2/auth/login', ['email' => $user->email, 'password' => 'Original123!', 'login_by' => 'email', 'user_type' => 'customer', 'identity_matrix' => 'web'])->assertOk()->assertJsonPath('user.email_verified', true);
    }

    public function test_duplicate_registration_and_wrong_password_fail(): void
    {
        $this->signup()->assertOk();
        $this->signup()->assertUnprocessable()->assertJsonValidationErrors('email_or_phone');
        $this->postJson('/api/v2/auth/login', ['email' => 'customer@example.com', 'password' => 'wrong', 'login_by' => 'email', 'identity_matrix' => 'web', 'user_type' => 'customer'])->assertUnauthorized();
    }

    public function test_api_signup_requires_email_ownership_even_when_legacy_web_verification_is_disabled(): void
    {
        Cache::put('business_settings', collect([(object) ['type' => 'email_verification', 'value' => 0]]));
        $this->signup()->assertOk()->assertJsonPath('user.email_verified', false);
        Notification::assertSentTo(User::first(), AppEmailVerificationNotification::class);
    }

    private function requestReset(): string
    {
        $this->postJson('/api/v2/auth/password/forget_request', ['user_type' => 'customer', 'send_code_by' => 'email', 'email_or_phone' => 'customer@example.com'])->assertOk()->assertJsonPath('result', true);
        return (string) Notification::sent(User::first(), AppEmailVerificationNotification::class)->last()->toMail(User::first())->viewData['array']['content'];
    }

    public function test_customer_reset_is_bound_to_email_single_use_and_revokes_tokens(): void
    {
        $this->signup()->assertOk();
        $registrationCode = User::first()->verification_code;
        $this->assertSame(1, User::first()->tokens()->count());
        $content = $this->requestReset();
        preg_match('/(\d{6})$/', $content, $matches);
        $payload = ['user_type' => 'customer', 'email_or_phone' => 'other@example.com', 'verification_code' => $matches[1], 'password' => 'Changed123!', 'password_confirmation' => 'Changed123!'];
        $this->postJson('/api/v2/auth/password/confirm_reset', $payload)->assertUnprocessable();
        $payload['email_or_phone'] = 'customer@example.com';
        $this->postJson('/api/v2/auth/password/confirm_reset', $payload)->assertOk()->assertJsonPath('result', true);
        $this->assertTrue(Hash::check('Changed123!', User::first()->password));
        $this->assertSame($registrationCode, User::first()->verification_code);
        $this->assertSame(0, User::first()->tokens()->count());
        $this->postJson('/api/v2/auth/password/confirm_reset', $payload)->assertUnprocessable();
    }

    public function test_expired_reset_and_more_than_five_wrong_attempts_fail(): void
    {
        $this->signup()->assertOk();
        $content = $this->requestReset(); preg_match('/(\d{6})$/', $content, $matches);
        $payload = ['user_type' => 'customer', 'email_or_phone' => 'customer@example.com', 'verification_code' => '000000', 'password' => 'Changed123!', 'password_confirmation' => 'Changed123!'];
        for ($i = 0; $i < 5; $i++) $this->postJson('/api/v2/auth/password/confirm_reset', $payload)->assertUnprocessable();
        $payload['verification_code'] = $matches[1];
        $this->postJson('/api/v2/auth/password/confirm_reset', $payload)->assertUnprocessable();
        $this->travel(11)->minutes();
        $this->postJson('/api/v2/auth/password/confirm_reset', $payload)->assertUnprocessable();
        $this->assertTrue(Hash::check('Original123!', User::first()->password));
    }

    public function test_resend_cooldown_replacement_and_expiry(): void
    {
        $this->signup()->assertOk();
        $this->requestReset();
        $resend = ['user_type' => 'customer', 'email_or_phone' => 'customer@example.com', 'verify_by' => 'email'];
        $this->postJson('/api/v2/auth/password/resend_code', $resend)->assertUnprocessable();
        $this->travel(61)->seconds();
        $this->postJson('/api/v2/auth/password/resend_code', $resend)->assertOk();
        $notification = Notification::sent(User::first(), AppEmailVerificationNotification::class)->last();
        preg_match('/(\d{6})$/', $notification->toMail(User::first())->viewData['array']['content'], $matches);
        $this->travel(11)->minutes();
        $this->postJson('/api/v2/auth/password/confirm_reset', [
            'user_type' => 'customer', 'email_or_phone' => 'customer@example.com', 'verification_code' => $matches[1],
            'password' => 'Changed123!', 'password_confirmation' => 'Changed123!',
        ])->assertUnprocessable();
        $this->assertTrue(Hash::check('Original123!', User::first()->password));
    }

    public function test_unknown_and_non_customer_reset_requests_return_same_response_without_mail(): void
    {
        $this->signup()->assertOk();
        Notification::fake();
        DB::table('users')->update(['user_type' => 'seller']);
        foreach (['customer@example.com', 'unknown@example.com'] as $email) {
            $this->postJson('/api/v2/auth/password/forget_request', ['user_type' => 'customer', 'send_code_by' => 'email', 'email_or_phone' => $email])->assertOk()->assertJsonPath('result', true);
        }
        Notification::assertNothingSent();
    }
}
