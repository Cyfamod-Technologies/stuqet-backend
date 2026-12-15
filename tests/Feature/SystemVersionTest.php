<?php

namespace Tests\Feature;

use App\Http\Controllers\SystemVersionController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SystemVersionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'system_version_test', 'database.connections.system_version_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''], 'cache.default' => 'array']);
        Schema::create('business_settings', function (Blueprint $t) {
            $t->id(); $t->string('type'); $t->string('value')->nullable(); $t->timestamps();
        });
        Cache::forget('business_settings');
    }

    public function test_saving_version_reuses_the_setting_and_refreshes_cached_version(): void
    {
        DB::table('business_settings')->insert(['type' => 'current_version', 'value' => '10.0.0']);
        $this->assertSame('10.0.0', get_setting('current_version'));
        $response = (new SystemVersionController)->update(Request::create('/', 'POST', ['current_version' => '10.0.1']));
        $this->assertSame(route('system_update'), $response->getTargetUrl());
        $this->assertSame('10.0.1', get_setting('current_version'));
        $this->assertSame(1, DB::table('business_settings')->where('type', 'current_version')->count());
    }

    public function test_invalid_version_does_not_change_saved_version(): void
    {
        DB::table('business_settings')->insert(['type' => 'current_version', 'value' => '10.0.0']);
        try {
            (new SystemVersionController)->update(Request::create('/', 'POST', ['current_version' => 'latest']));
            $this->fail('Expected invalid version.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('current_version', $e->errors());
            $this->assertSame('10.0.0', DB::table('business_settings')->value('value'));
        }
    }

    public function test_version_write_requires_admin_authentication_and_system_update_permission(): void
    {
        $route = app('router')->getRoutes()->getByName('system.version.update');
        $this->assertSame(['POST'], $route->methods());
        foreach (['web', 'auth', 'admin', 'permission:system_update'] as $middleware) {
            $this->assertContains($middleware, $route->gatherMiddleware());
        }
    }
    public function test_mobile_form_updates_all_four_api_versions_and_refreshes_cache(): void
    {
        config(['app.system_key' => 'version-test-key']);
        $this->withHeader('System-Key', 'version-test-key');
        $this->assertSame('1.0.0', get_setting('customer_android_min_version', '1.0.0'));
        $input = [
            'customer_android_min_version' => '1.2.0', 'customer_ios_min_version' => '1.3.0',
            'vendor_android_min_version' => '2.1.0', 'vendor_ios_min_version' => '2.2.0',
        ];
        (new SystemVersionController)->updateMobile(Request::create('/', 'POST', $input));
        foreach (\App\Support\MobileVersions::FIELDS as $field => [$app, $platform]) {
            $this->getJson('/api/v2/get-app-version?app='.$app.'&platform='.$platform)
                ->assertOk()->assertJsonPath('version', $input[$field]);
        }
        $this->assertSame(4, DB::table('business_settings')->count());
        (new SystemVersionController)->updateMobile(Request::create('/', 'POST', $input));
        $this->assertSame(4, DB::table('business_settings')->count());
    }

    public function test_mobile_versions_fall_back_to_existing_config_before_admin_save(): void
    {
        config(['mobile.customer.android' => '1.5.0', 'mobile.vendor.ios' => '3.0.0']);
        $this->assertSame('1.5.0', \App\Support\MobileVersions::minimum('customer', 'android'));
        $this->assertSame('3.0.0', \App\Support\MobileVersions::minimum('vendor', 'ios'));
    }

    public function test_invalid_mobile_version_prevents_partial_updates(): void
    {
        $input = array_fill_keys(array_keys(\App\Support\MobileVersions::FIELDS), '1.0.0');
        $input['vendor_ios_min_version'] = 'latest';
        try {
            (new SystemVersionController)->updateMobile(Request::create('/', 'POST', $input));
            $this->fail('Expected invalid mobile version.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('vendor_ios_min_version', $e->errors());
            $this->assertSame(0, DB::table('business_settings')->count());
        }
    }

    public function test_mobile_version_write_requires_admin_and_update_permission(): void
    {
        $route = app('router')->getRoutes()->getByName('system.mobile-versions.update');
        $this->assertSame(['POST'], $route->methods());
        foreach (['web', 'auth', 'admin', 'permission:system_update'] as $middleware) {
            $this->assertContains($middleware, $route->gatherMiddleware());
        }
    }

}
