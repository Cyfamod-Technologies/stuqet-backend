<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class StorefrontContentTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'content_test', 'database.connections.content_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''], 'app.system_key' => 'test-key']);
        \Illuminate\Support\Facades\Cache::flush();
        foreach (['translations', 'app_translations'] as $name) Schema::create($name, function (Blueprint $table) { $table->id(); $table->string('lang'); $table->string('lang_key'); $table->text('lang_value'); $table->timestamps(); });
        Schema::create('pages', function (Blueprint $table) { $table->id(); $table->string('type'); $table->string('slug'); $table->string('title'); $table->text('content')->nullable(); });
        Schema::create('page_translations', function (Blueprint $table) { $table->id(); $table->integer('page_id'); $table->string('lang'); $table->string('title'); $table->text('content')->nullable(); });
        Schema::create('business_settings', function (Blueprint $table) { $table->id(); $table->string('type'); $table->text('value')->nullable(); $table->timestamps(); });
        $this->withHeader('System-Key', 'test-key');
    }

    public function test_admin_page_edits_are_reflected_and_unsafe_markup_is_removed(): void
    {
        DB::table('pages')->insert(['id' => 1, 'type' => 'terms_conditions_page', 'slug' => 'terms', 'title' => 'Terms', 'content' => '<p>Approved terms.</p><script>alert(1)</script>']);
        $this->getJson('/api/v2/storefront/content/terms')->assertOk()->assertJsonPath('data.published', true)->assertJsonPath('data.content', '<p>Approved terms.</p>');
        DB::table('pages')->where('id', 1)->update(['content' => '<p>Updated terms.</p>']);
        $this->getJson('/api/v2/storefront/content/terms')->assertOk()->assertJsonPath('data.content', '<p>Updated terms.</p>');
        $this->getJson('/api/v2/storefront/content/private-page')->assertNotFound();
        $this->getJson('/api/v2/storefront/content/privacy')->assertOk()->assertJsonPath('data.published', false);
    }

    public function test_admin_can_update_verification_sender_without_rewriting_runtime_environment(): void
    {
        $controller = app(\App\Http\Controllers\BusinessSettingsController::class);
        $request = \Illuminate\Http\Request::create('/admin/env_key_update', 'POST', ['types' => ['MAIL_FROM_ADDRESS', 'MAIL_FROM_NAME'], 'MAIL_FROM_ADDRESS' => 'mail@example.com', 'MAIL_FROM_NAME' => 'Stuqet Team']);
        $controller->env_key_update($request);
        $this->assertSame('mail@example.com', DB::table('business_settings')->where('type', 'mail_from_address')->value('value'));
        $mail = \App\Support\VerificationMail::make('123456', 'account', (object) ['name' => 'Customer']);
        $this->assertSame(['mail@example.com', 'Stuqet Team'], $mail->from);
        $this->getJson('/api/v2/business-settings')->assertJsonCount(0, 'data');
    }

    public function test_contact_settings_are_public_but_smtp_credentials_are_not(): void
    {
        DB::table('business_settings')->insert([
            ['type' => 'contact_email', 'value' => 'support@example.com'],
            ['type' => 'contact_hours', 'value' => 'Monday to Friday'],
            ['type' => 'MAIL_PASSWORD', 'value' => 'private-test-value'],
        ]);
        $this->getJson('/api/v2/business-settings')->assertOk()->assertJsonCount(2, 'data')->assertJsonFragment(['type' => 'contact_hours', 'value' => 'Monday to Friday'])->assertDontSee('private-test-value');
        DB::table('business_settings')->where('type', 'contact_email')->update(['value' => 'updated@example.com']);
        $this->getJson('/api/v2/business-settings')->assertJsonFragment(['type' => 'contact_email', 'value' => 'updated@example.com']);
    }
}
