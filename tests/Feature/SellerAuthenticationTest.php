<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\V2\AuthController;
use App\Http\Controllers\Api\V2\PasswordResetController;
use App\Http\Controllers\Api\V2\Seller\ShopController;
use App\Http\Requests\SellerRegistrationRequest;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
use App\Models\User;
use App\Notifications\SellerRegistrationCode;
use App\Services\SellerEmailVerification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Validation\ValidationException;

class SellerAuthenticationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        config(['database.default' => 'seller_auth_test', 'database.connections.seller_auth_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            foreach (['name', 'email', 'phone', 'user_type', 'password'] as $field) $table->string($field)->nullable();
            $table->string('verification_code')->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('school_email')->nullable()->unique();
            $table->timestamp('school_email_verified_at')->nullable();
            $table->boolean('banned')->default(false);
            $table->timestamps();
        });
        Schema::create('schools', function (Blueprint $table) {
            $table->id(); $table->boolean('is_active'); $table->json('student_email_domains')->nullable();
        });
        DB::table('schools')->insert(['id' => 1, 'is_active' => true, 'student_email_domains' => json_encode(['school.edu.ng'])]);
        Schema::create('shops', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            foreach (['name', 'address', 'business_category', 'student_status', 'slug', 'business_info'] as $field) $table->text($field)->nullable();
            $table->unsignedBigInteger('school_id')->nullable();
            $table->integer('registration_approval')->default(0);
            $table->timestamps();
        });
        Schema::create('uploads', function (Blueprint $table) { $table->id(); $table->softDeletes(); });
        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id(); $table->morphs('tokenable'); $table->string('name');
            $table->string('token', 64)->unique(); $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable(); $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });
        foreach (['translations', 'app_translations'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->string('lang');
                $table->string('lang_key');
                $table->text('lang_value');
                $table->timestamps();
            });
        }
        Schema::create('business_settings', function (Blueprint $table) {
            $table->id(); $table->string('type'); $table->string('value');
        });
        DB::table('business_settings')->insert(['type' => 'email_verification', 'value' => '0']);
    }

    public function test_registration_route_is_public_and_creates_pending_shop_without_token(): void
    {
        $route = app('router')->getRoutes()->match(Request::create('/api/v2/seller/shops/create', 'POST'));
        $this->assertNotContains('auth:sanctum', $route->gatherMiddleware());
        $request = SellerRegistrationRequest::create('/', 'POST', [
            'name' => 'Test Seller', 'email' => 'seller@example.test', 'phone' => '08012345678',
            'password' => 'Password123!', 'shop_name' => 'Test Shop', 'address' => 'Campus',
            'business_category' => 'product', 'student_status' => 'student', 'school_id' => 1,
            'school_email' => 'student@school.edu.ng',
        ]);
        $response = (new ShopController)->store($request);
        $this->assertSame(201, $response->status());
        $this->assertArrayNotHasKey('access_token', $response->getData(true));
        $shop = DB::table('shops')->first();
        $this->assertSame(0, $shop->registration_approval);
        $this->assertSame('student@school.edu.ng', json_decode($shop->business_info, true)['school_email']);
        $this->assertNull(DB::table('users')->value('email_verified_at'));
        Notification::assertSentOnDemandTimes(SellerRegistrationCode::class, 2);
        $login = (new AuthController)->login(Request::create('/', 'POST', [
            'email' => 'seller@example.test', 'password' => 'Password123!', 'user_type' => 'seller', 'login_by' => 'email',
        ]));
        $this->assertSame(202, $login->status());
        $this->assertSame('verification_required', $login->getData(true)['code']);
        $token = $response->getData(true)['verification_token'];
        $codes = Notification::sent(new AnonymousNotifiable, SellerRegistrationCode::class);
        $verification = new SellerEmailVerification;
        $partial = $verification->handle($token, 'confirm', 'account', $codes->first(fn ($n) => $n->purpose === 'account')->code);
        $this->assertTrue($partial['emails'][0]['verified']);
        $this->assertFalse($partial['emails'][1]['verified']);
        $this->assertSame(0, DB::table('personal_access_tokens')->count());
        $complete = $verification->handle($token, 'confirm', 'school', $codes->first(fn ($n) => $n->purpose === 'school')->code)->getData(true);
        $this->assertNotEmpty($complete['access_token']);
        $this->assertTrue($complete['user']['email_verified']);
        $this->assertSame(1, DB::table('shops')->value('registration_approval'));
        $this->assertNotEmpty(json_decode(DB::table('shops')->value('business_info'), true)['school_email_verified_at']);
        $this->assertNotNull(DB::table('users')->value('school_email_verified_at'));
        try {
            $verification->handle($token, 'confirm', 'school', $codes->first(fn ($n) => $n->purpose === 'school')->code);
            $this->fail('Consumed verification token was accepted.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('verification_token', $error->errors());
        }
    }

    private function pendingSeller(bool $student = false): User
    {
        $id = DB::table('users')->insertGetId(['name' => 'Pending', 'email' => 'pending@example.test', 'school_email' => $student ? 'student@school.edu.ng' : null, 'user_type' => 'seller', 'password' => Hash::make('Password123!')]);
        DB::table('shops')->insert(['user_id' => $id, 'student_status' => $student ? 'student' : 'non_student', 'school_id' => $student ? 1 : null, 'business_info' => json_encode(['registration_email_verification_required' => true, 'school_email' => 'student@school.edu.ng'])]);
        return User::findOrFail($id);
    }

    public function test_non_student_only_needs_account_email_and_invalid_codes_cannot_unlock_access(): void
    {
        $user = $this->pendingSeller();
        $verification = new SellerEmailVerification;
        $challenge = $verification->start($user);
        $this->assertCount(1, $challenge['emails']);
        $code = Notification::sent(new AnonymousNotifiable, SellerRegistrationCode::class)->first()->code;
        $wrong = $code === '111111' ? '222222' : '111111';
        try {
            $verification->handle($challenge['verification_token'], 'confirm', 'account', $wrong);
            $this->fail('Wrong code accepted');
        } catch (ValidationException $error) { $this->assertArrayHasKey('code', $error->errors()); }
        $this->assertNull($user->fresh()->email_verified_at);
        $result = $verification->handle($challenge['verification_token'], 'confirm', 'account', $code)->getData(true);
        $this->assertNotEmpty($result['access_token']);
        $this->assertSame(1, $user->fresh()->shop->registration_approval);
    }

    public function test_codes_expire_and_resend_invalidates_old_code_and_enforces_cooldown(): void
    {
        $verification = new SellerEmailVerification;
        $challenge = $verification->start($this->pendingSeller());
        $token = $challenge['verification_token'];
        try {
            $verification->handle($token, 'resend', 'account');
            $this->fail('Resend cooldown bypassed');
        } catch (ValidationException $error) { $this->assertArrayHasKey('code', $error->errors()); }
        $this->travel(11)->minutes();
        $code = Notification::sent(new AnonymousNotifiable, SellerRegistrationCode::class)->first()->code;
        try {
            $verification->handle($token, 'confirm', 'account', $code);
            $this->fail('Expired code accepted');
        } catch (ValidationException $error) { $this->assertArrayHasKey('code', $error->errors()); }
        $new = $verification->handle($token, 'resend', 'account');
        $this->assertFalse($new['delivery_failed']);
        $this->travel(10)->minutes();
        try {
            $verification->handle($token, 'status');
            $this->fail('Expired challenge accepted');
        } catch (ValidationException $error) { $this->assertArrayHasKey('verification_token', $error->errors()); }
    }

    public function test_five_incorrect_attempts_lock_the_code_until_resend(): void
    {
        $verification = new SellerEmailVerification;
        $challenge = $verification->start($this->pendingSeller());
        $token = $challenge['verification_token'];
        $code = Notification::sent(new AnonymousNotifiable, SellerRegistrationCode::class)->first()->code;
        for ($attempt = 0; $attempt < 5; $attempt++) {
            try {
                $verification->handle($token, 'confirm', 'account', '000000');
                $this->fail('Wrong code accepted');
            } catch (ValidationException $error) { $this->assertArrayHasKey('code', $error->errors()); }
        }
        try {
            $verification->handle($token, 'confirm', 'account', $code);
            $this->fail('Locked code accepted');
        } catch (ValidationException $error) { $this->assertArrayHasKey('code', $error->errors()); }
        $this->travel(61)->seconds();
        $verification->handle($token, 'resend', 'account');
        $newCode = Notification::sent(new AnonymousNotifiable, SellerRegistrationCode::class)->last()->code;
        $this->assertNotSame($code, $newCode);
        try {
            $verification->handle($token, 'confirm', 'account', $code);
            $this->fail('Old code accepted after resend');
        } catch (ValidationException $error) { $this->assertArrayHasKey('code', $error->errors()); }
        $this->assertNotEmpty($verification->handle($token, 'confirm', 'account', $newCode)->getData(true)['access_token']);
    }

    public function test_a_code_cannot_verify_an_email_changed_after_it_was_sent(): void
    {
        $user = $this->pendingSeller();
        $verification = new SellerEmailVerification;
        $challenge = $verification->start($user);
        $code = Notification::sent(new AnonymousNotifiable, SellerRegistrationCode::class)->first()->code;
        $user->email = 'changed@example.test';
        $user->save();
        $this->expectException(ValidationException::class);
        $verification->handle($challenge['verification_token'], 'confirm', 'account', $code);
    }

    public function test_delivery_failure_does_not_verify_or_approve_the_user(): void
    {
        Notification::shouldReceive('route')->andThrow(new \RuntimeException('Test mail delivery failed'));
        $user = $this->pendingSeller();
        $challenge = (new SellerEmailVerification)->start($user);
        $this->assertTrue($challenge['delivery_failed']);
        $this->assertNull($user->fresh()->email_verified_at);
        $this->assertSame(0, $user->shop->registration_approval);
        $this->assertSame(0, DB::table('personal_access_tokens')->count());
    }

    public function test_school_email_cannot_be_reused_across_product_and_food_registration(): void
    {
        $request = fn ($email, $category) => SellerRegistrationRequest::create('/', 'POST', [
            'name' => 'Vendor', 'email' => $email, 'phone' => '08012345678', 'password' => 'Password123!',
            'shop_name' => 'Shop', 'address' => 'Campus', 'business_category' => $category,
            'student_status' => 'student', 'school_id' => 1, 'school_email' => 'Student@SCHOOL.EDU.NG',
        ]);
        $controller = new ShopController;
        $controller->store($request('product@example.test', 'product'));
        $this->assertSame('student@school.edu.ng', DB::table('users')->value('school_email'));
        try {
            // Directly exercise the DB constraint even when request validation is bypassed.
            $controller->store($request('food@example.test', 'food'));
            $this->fail('Duplicate school email accepted');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('school_email', $error->errors());
        }
        $this->assertSame(1, DB::table('users')->count());
        $this->assertSame(1, DB::table('shops')->count());
    }

    public function test_food_registration_uses_the_same_email_verification_flow(): void
    {
        $request = SellerRegistrationRequest::create('/', 'POST', [
            'name' => 'Food Vendor', 'email' => 'food@example.test', 'phone' => '08012345678', 'password' => 'Password123!',
            'shop_name' => 'Lunch', 'address' => 'Campus', 'business_category' => 'food', 'student_status' => 'non_student',
        ]);
        $response = (new ShopController)->store($request)->getData(true);
        $this->assertSame('food', DB::table('shops')->value('business_category'));
        $this->assertCount(1, $response['emails']);
        $code = Notification::sent(new AnonymousNotifiable, SellerRegistrationCode::class)->first()->code;
        $complete = (new SellerEmailVerification)->handle($response['verification_token'], 'confirm', 'account', $code)->getData(true);
        $this->assertNotEmpty($complete['access_token']);
    }

    public function test_changing_school_email_clears_its_verification_timestamp(): void
    {
        $user = $this->pendingSeller(true);
        $user->school_email_verified_at = now();
        $user->save();
        $user->school_email = 'other@school.edu.ng';
        $user->save();
        $this->assertNull($user->fresh()->school_email_verified_at);
    }

    public function test_approved_seller_login_returns_a_usable_token_and_logout_revokes_it(): void
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Approved Seller', 'email' => 'approved@example.test',
            'user_type' => 'seller', 'password' => Hash::make('Password123!'),
        ]);
        DB::table('shops')->insert(['user_id' => $id, 'registration_approval' => 1]);
        $controller = new AuthController;
        $payload = ['email' => 'approved@example.test', 'password' => 'Password123!', 'user_type' => 'seller', 'login_by' => 'email'];
        $login = $controller->login(Request::create('/', 'POST', $payload))->getData(true);
        $this->assertTrue($login['result']);
        $token = \Laravel\Sanctum\PersonalAccessToken::findToken($login['access_token']);
        $this->assertSame($id, $token->tokenable_id);
        $user = $token->tokenable->withAccessToken($token);
        $request = Request::create('/api/v2/auth/logout', 'GET');
        $request->setUserResolver(fn () => $user);
        $this->assertTrue($controller->logout($request)->getData(true)['result']);
        $this->assertNull(\Laravel\Sanctum\PersonalAccessToken::findToken($login['access_token']));
        $wrong = $controller->login(Request::create('/', 'POST', array_replace($payload, ['password' => 'Wrong123!'])));
        $this->assertSame(401, $wrong->status());
    }

    public function test_seller_reset_code_is_scoped_to_the_email_and_user_type(): void
    {
        $password = Hash::make('Original123!');
        DB::table('users')->insert([
            ['email' => 'seller@example.test', 'user_type' => 'seller', 'password' => $password, 'verification_code' => '123456'],
            ['email' => 'customer@example.test', 'user_type' => 'customer', 'password' => $password, 'verification_code' => '123456'],
        ]);
        $controller = new PasswordResetController;
        $payload = ['user_type' => 'seller', 'verification_code' => '123456', 'password' => 'Changed123!', 'password_confirmation' => 'Changed123!'];
        $wrong = $controller->confirmReset(Request::create('/', 'POST', $payload + ['email_or_phone' => 'customer@example.test']));
        $this->assertFalse($wrong->getData(true)['result']);
        $success = $controller->confirmReset(Request::create('/', 'POST', $payload + ['email_or_phone' => 'seller@example.test']));
        $this->assertTrue($success->getData(true)['result']);
        $seller = DB::table('users')->where('user_type', 'seller')->first();
        $this->assertTrue(Hash::check('Changed123!', $seller->password));
        $this->assertNull($seller->verification_code);
        $this->assertSame($password, DB::table('users')->where('user_type', 'customer')->value('password'));
        $this->assertFalse($controller->confirmReset(Request::create('/', 'POST', $payload + ['email_or_phone' => 'seller@example.test']))->getData(true)['result']);
    }
}
