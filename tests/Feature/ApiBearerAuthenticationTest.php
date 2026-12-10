<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ApiBearerAuthenticationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'bearer_test', 'database.connections.bearer_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        Schema::create('users', function (Blueprint $table) { $table->id(); $table->string('user_type'); $table->timestamps(); });
        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id(); $table->morphs('tokenable'); $table->string('name'); $table->string('token', 64);
            $table->text('abilities')->nullable(); $table->timestamp('last_used_at')->nullable(); $table->timestamp('expires_at')->nullable(); $table->timestamps();
        });
    }

    private function user(string $type): User
    {
        $user = new User; $user->user_type = $type; $user->save(); return $user;
    }

    public function test_explicit_seller_token_is_not_overridden_by_an_admin_browser_session(): void
    {
        $admin = $this->user('admin'); $seller = $this->user('seller');
        Auth::guard('web')->login($admin);
        $request = Request::create('/api/v2/seller/profile', 'GET', [], [], [], ['HTTP_AUTHORIZATION' => 'Bearer '.$seller->createToken('seller')->plainTextToken]);
        app()->instance('request', $request);
        $middleware = app(\App\Http\Middleware\PreferApiBearerToken::class);
        $response = $middleware->handle($request, function () use ($seller) {
            $this->assertSame($seller->id, Auth::guard('sanctum')->user()->id);
            return response('ok');
        });
        $this->assertSame(200, $response->status());
        $this->assertSame(['web'], config('sanctum.guard'));
        $this->assertSame($admin->id, Auth::guard('web')->user()->id);
    }

    public function test_invalid_bearer_does_not_fall_back_to_browser_session(): void
    {
        Auth::guard('web')->login($this->user('admin'));
        $request = Request::create('/api/v2/seller/profile', 'GET', [], [], [], ['HTTP_AUTHORIZATION' => 'Bearer invalid-token']);
        app()->instance('request', $request);
        app(\App\Http\Middleware\PreferApiBearerToken::class)->handle($request, function () {
            $this->assertNull(Auth::guard('sanctum')->user()); return response('ok');
        });
    }

    public function test_cookie_only_authentication_remains_available_without_a_bearer(): void
    {
        $admin = $this->user('admin'); Auth::guard('web')->login($admin);
        $request = Request::create('/api/v2/auth/user'); app()->instance('request', $request);
        app(\App\Http\Middleware\PreferApiBearerToken::class)->handle($request, function () use ($admin) {
            $this->assertSame($admin->id, Auth::guard('sanctum')->user()->id); return response('ok');
        });
    }
}
