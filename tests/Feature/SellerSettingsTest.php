<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\V2\Seller\SettingsController;
use App\Http\Controllers\Api\V2\Seller\ShopController;
use App\Http\Controllers\Api\V2\Seller\WithdrawRequestController;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SellerSettingsTest extends TestCase
{
    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'seller_settings_test', 'database.connections.seller_settings_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        Schema::create('users', function (Blueprint $table) {
            $table->id(); $table->string('name'); $table->string('email')->nullable(); $table->string('phone')->nullable();
            $table->string('password'); $table->string('user_type'); $table->boolean('banned')->default(false); $table->timestamps();
        });
        Schema::create('follow_sellers', function (Blueprint $table) { $table->bigInteger('user_id'); $table->bigInteger('shop_id'); });
        Schema::create('shops', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('user_id'); $table->decimal('admin_to_pay', 16, 2)->default(10000);
            foreach (['name', 'address', 'phone', 'meta_title', 'meta_description', 'logo', 'sliders', 'facebook', 'instagram', 'google', 'twitter', 'youtube', 'bank_name', 'bank_acc_name', 'bank_acc_no', 'bank_routing_no', 'top_banner_image', 'top_banner_link', 'slug'] as $field) $table->string($field)->nullable();
            $table->decimal('shipping_cost', 10, 2)->default(500); $table->integer('cash_on_delivery_status')->default(0); $table->integer('bank_payment_status')->default(0); $table->timestamps();
        });
        Schema::create('uploads', function (Blueprint $table) { $table->id(); $table->integer('user_id'); $table->string('type'); $table->string('file_name')->nullable(); $table->string('file_original_name')->nullable(); $table->string('extension')->nullable(); $table->integer('file_size')->nullable(); $table->timestamps(); $table->string('external_link')->nullable(); $table->softDeletes(); });
        Schema::create('addresses', function (Blueprint $table) {
            $table->id(); $table->integer('user_id'); $table->string('address'); $table->integer('country_id')->nullable(); $table->integer('area_id')->nullable(); $table->string('phone'); $table->integer('set_default')->default(0); $table->integer('city_id')->nullable(); $table->integer('state_id')->nullable(); $table->timestamps();
        });
        Schema::create('countries', function (Blueprint $table) { $table->id(); $table->string('name'); $table->integer('status')->default(1); });
        Schema::create('states', function (Blueprint $table) { $table->id(); $table->string('name'); $table->integer('country_id'); $table->integer('status')->default(1); });
        Schema::create('cities', function (Blueprint $table) { $table->id(); $table->string('name'); $table->integer('country_id'); $table->integer('state_id'); $table->integer('status')->default(1); });
        DB::table('countries')->insert([['id' => 1, 'name' => 'Nigeria'], ['id' => 2, 'name' => 'Other country']]);
        DB::table('states')->insert([['id' => 1, 'name' => 'Lagos', 'country_id' => 1], ['id' => 2, 'name' => 'Other state', 'country_id' => 2]]);
        DB::table('cities')->insert([['id' => 1, 'name' => 'Ikeja', 'country_id' => 1, 'state_id' => 1], ['id' => 2, 'name' => 'Other city', 'country_id' => 2, 'state_id' => 2]]);
        Schema::create('personal_access_tokens', function (Blueprint $table) { $table->id(); $table->morphs('tokenable'); $table->string('name'); $table->string('token', 64); $table->text('abilities')->nullable(); $table->timestamp('last_used_at')->nullable(); $table->timestamp('expires_at')->nullable(); $table->timestamps(); });
        Schema::create('seller_withdraw_requests', function (Blueprint $table) { $table->id(); $table->integer('user_id'); $table->decimal('amount', 16, 2); $table->text('message')->nullable(); $table->integer('status')->default(0); $table->integer('viewed')->default(0); $table->timestamps(); });
        Schema::create('payments', function (Blueprint $table) { $table->id(); $table->integer('seller_id'); $table->decimal('amount', 16, 2); $table->string('payment_method'); $table->string('txn_code')->nullable(); $table->timestamps(); });
        Schema::create('commission_histories', function (Blueprint $table) { $table->id(); $table->integer('seller_id'); $table->integer('order_id')->nullable(); $table->decimal('admin_commission', 16, 2); $table->decimal('seller_earning', 16, 2); $table->timestamps(); });
        Schema::create('orders', function (Blueprint $table) { $table->id(); $table->integer('seller_id')->nullable(); $table->string('code'); $table->string('delivery_status')->nullable(); });
        Schema::table('shops', fn (Blueprint $table) => $table->text('business_info')->nullable());
        Schema::create('products', function (Blueprint $table) { $table->id(); $table->integer('user_id'); $table->integer('digital')->default(0); $table->integer('auction_product')->default(0); $table->integer('wholesale_product')->default(0); });
        Schema::create('order_details', function (Blueprint $table) { $table->id(); $table->integer('seller_id'); $table->string('payment_status'); $table->decimal('price', 16, 2); });
        foreach (['translations', 'app_translations'] as $name) Schema::create($name, function (Blueprint $table) { $table->id(); $table->string('lang'); $table->string('lang_key'); $table->text('lang_value'); $table->timestamps(); });
        Cache::put('business_settings', collect([
            (object) ['type' => 'minimum_seller_amount_withdraw', 'value' => 3000],
            (object) ['type' => 'decimal_separator', 'value' => 1], (object) ['type' => 'no_of_decimals', 'value' => 2], (object) ['type' => 'symbol_format', 'value' => 1],
        ]));
        session()->put('currency_symbol', '₦');
        $this->seller = new User;
        $this->seller->name = 'Vendor'; $this->seller->user_type = 'seller'; $this->seller->password = Hash::make('Original123!'); $this->seller->save();
        DB::table('shops')->insert(['user_id' => $this->seller->id, 'name' => 'Shop', 'address' => 'Campus', 'sliders' => '8', 'bank_name' => 'Original bank']);
        $this->actingAs($this->seller);
    }

    private function request(array $input = []): Request
    {
        $request = Request::create('/', 'POST', $input);
        $request->setUserResolver(fn () => $this->seller);
        return $request;
    }

    public function test_dashboard_counters_use_owned_counts_without_loading_product_rows(): void
    {
        DB::table('products')->insert([['user_id' => $this->seller->id], ['user_id' => 999]]);
        DB::table('follow_sellers')->insert(['user_id' => 999, 'shop_id' => 1]);
        $queries = [];
        DB::listen(function ($query) use (&$queries) { $queries[] = $query->sql; });
        $data = (new ShopController)->app_dashboard_counters()->getData(true);
        $this->assertSame(['products_count' => 1, 'followers' => 1], $data);
        $this->assertCount(0, array_filter($queries, fn ($sql) => str_contains($sql, 'product_stocks') || str_contains($sql, 'product_translations')));
    }

    public function test_private_shop_settings_return_saved_follower_count(): void
    {
        DB::table('follow_sellers')->insert(['user_id' => 999, 'shop_id' => 1]);
        $response = (new ShopController)->info()->toResponse($this->request())->getData(true);
        $this->assertSame(1, $response['data']['followers']);
    }

    public function test_admin_profile_displays_the_saved_shop_address_without_a_shipping_address(): void
    {
        (new SettingsController)->updateShop($this->request(['address' => '12 Campus Road <Annex>']));
        $shop = Shop::where('user_id', $this->seller->id)->firstOrFail();
        $shop->phone = '+2348000000000';
        $this->assertSame(0, DB::table('addresses')->where('user_id', $this->seller->id)->count());
        $html = view('backend.sellers.profile.shop_address', compact('shop'))->render();
        $this->assertStringContainsString('Shop Address', $html);
        $this->assertStringContainsString('+2348000000000', $html);
        $this->assertStringContainsString('12 Campus Road &lt;Annex&gt;', $html);
        $this->assertStringNotContainsString('<Annex>', $html);
    }

    public function test_admin_profile_handles_a_missing_shop_address(): void
    {
        $shop = (new Shop)->forceFill(['address' => null]);
        $html = view('backend.sellers.profile.shop_address', compact('shop'))->render();
        $this->assertStringContainsString('Not provided', $html);
    }

    public function test_partial_shop_saves_preserve_other_cards_and_cannot_change_the_balance(): void
    {
        (new SettingsController)->updateShop($this->request(['name' => 'Updated Shop', 'address' => 'New address', 'admin_to_pay' => 999999]));
        $shop = Shop::first();
        $this->assertSame('Updated Shop', $shop->name);
        $this->assertSame('8', $shop->sliders);
        $this->assertSame('Original bank', $shop->bank_name);
        $this->assertEquals(10000, $shop->admin_to_pay);
        (new SettingsController)->updateShop($this->request(['facebook' => 'https://facebook.com/shop']));
        $this->assertSame('Updated Shop', $shop->fresh()->name);
    }

    public function test_profile_save_and_password_change_check_ownership_and_current_password(): void
    {
        $controller = new SettingsController;
        $controller->updateProfile($this->request(['name' => 'New name', 'phone' => '08012345678', 'user_type' => 'admin']));
        $this->assertSame('New name', $this->seller->fresh()->name);
        $this->assertSame('seller', $this->seller->fresh()->user_type);
        try {
            $controller->updateProfile($this->request(['current_password' => 'wrong', 'new_password' => 'Changed123!', 'confirm_password' => 'Changed123!']));
            $this->fail('Wrong current password was accepted');
        } catch (ValidationException $error) { $this->assertArrayHasKey('current_password', $error->errors()); }
        $this->seller->createToken('other device');
        $controller->updateProfile($this->request(['current_password' => 'Original123!', 'new_password' => 'Changed123!', 'confirm_password' => 'Changed123!']));
        $this->assertTrue(Hash::check('Changed123!', $this->seller->fresh()->password));
        $this->assertSame(0, DB::table('personal_access_tokens')->count());
    }

    public function test_banner_uses_an_owned_image_and_returns_it_in_private_shop_settings(): void
    {
        DB::table('uploads')->insert(['id' => 8, 'user_id' => $this->seller->id, 'type' => 'image', 'file_name' => 'uploads/banner.jpg']);
        (new SettingsController)->updateBanner($this->request(['top_banner_image' => 8, 'top_banner_link' => 'https://example.test/shop']));
        DB::table('shops')->update(['sliders' => null]);
        $response = (new ShopController)->info()->toResponse($this->request())->getData(true);
        $this->assertEquals(500, $response['data']['shipping_cost']);
        $this->assertStringContainsString('uploads/banner.jpg', $response['data']['banner']);
        $this->assertSame('https://example.test/shop', $response['data']['banner_link']);
        $this->assertEquals(3000, $response['data']['minimum_withdrawal']);
    }

    public function test_address_updates_are_scoped_and_default_selection_is_persisted(): void
    {
        $controller = new SettingsController;
        $a = $controller->saveAddress($this->request(['address' => 'Campus', 'country_id' => 1, 'state_id' => 1, 'city_id' => 1, 'phone' => '08012345678']))->getData(true)['data'];
        $b = $controller->saveAddress($this->request(['address' => 'Campus two', 'country_id' => 1, 'state_id' => 1, 'city_id' => 1, 'phone' => '08012345678']))->getData(true)['data'];
        $controller->defaultAddress($this->request(), $b['id']);
        $this->assertSame(1, DB::table('addresses')->where('set_default', 1)->count());
        $this->assertEquals($b['id'], DB::table('addresses')->where('set_default', 1)->value('id'));
        $rows = $controller->addresses($this->request())->getData(true)['data'];
        $this->assertSame('Ikeja', $rows[0]['city']);
        DB::table('addresses')->where('id', $a['id'])->update(['user_id' => 999]);
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        $controller->deleteAddress($this->request(), $a['id']);
    }

    public function test_address_location_ids_must_belong_to_the_selected_country_and_state(): void
    {
        foreach ([['country_id' => 1, 'state_id' => 2, 'city_id' => 2], ['country_id' => 1, 'state_id' => 1, 'city_id' => 2]] as $location) {
            try {
                (new SettingsController)->saveAddress($this->request($location + ['address' => 'Campus', 'phone' => '08012345678']));
                $this->fail('Mismatched locations were accepted');
            } catch (ValidationException $error) { $this->assertNotEmpty($error->errors()); }
        }
        $this->assertSame(0, DB::table('addresses')->count());
    }

    public function test_editing_address_uses_existing_location_ids_and_clears_the_old_area(): void
    {
        $controller = new SettingsController;
        $row = $controller->saveAddress($this->request(['address' => 'Campus', 'phone' => '08012345678', 'country_id' => 1, 'state_id' => 1, 'city_id' => 1]))->getData(true)['data'];
        DB::table('addresses')->where('id', $row['id'])->update(['area_id' => 10]);
        $controller->saveAddress($this->request(['id' => $row['id'], 'address' => 'New address', 'phone' => '08012345678', 'country_id' => 2, 'state_id' => 2, 'city_id' => 2]));
        $this->assertEquals(2, DB::table('addresses')->value('country_id'));
        $this->assertNull(DB::table('addresses')->value('area_id'));
        $this->assertFalse(Schema::hasColumn('addresses', 'city_name'));
        $this->assertFalse(Schema::hasColumn('addresses', 'state_name'));
    }

    public function test_withdrawals_use_the_backend_minimum_and_reserve_pending_requests(): void
    {
        DB::table('shops')->where('user_id', $this->seller->id)->update(['bank_acc_no' => '0123456789', 'bank_routing_no' => '058', 'bank_acc_name' => 'Verified Seller', 'business_info' => json_encode(['bank_verification' => ['account_number' => '0123456789', 'bank_code' => '058', 'account_name' => 'Verified Seller', 'verified_at' => now()->toISOString()]])]);
        $controller = new WithdrawRequestController;
        $controller->store($this->request(['amount' => 6000, 'message' => 'First request']));
        $this->assertSame(1, DB::table('seller_withdraw_requests')->count());
        $history = $controller->index()->toResponse($this->request())->getData(true);
        $this->assertSame('First request', $history['data'][0]['message']);
        $this->assertSame(0, $history['data'][0]['status_code']);
        $settings = (new ShopController)->info()->toResponse($this->request())->getData(true)['data'];
        $this->assertEquals(6000, $settings['pending_withdrawal']);
        $this->assertEquals(4000, $settings['available_balance']);
        try {
            $controller->store($this->request(['amount' => 5000]));
            $this->fail('Pending request did not reserve balance');
        } catch (ValidationException $error) { $this->assertArrayHasKey('amount', $error->errors()); }
        $controller->store($this->request(['amount' => 4000]));
        $this->assertSame(2, DB::table('seller_withdraw_requests')->count());
        $this->assertEquals(10000, DB::table('shops')->value('admin_to_pay'));
        $this->expectException(ValidationException::class);
        $controller->store($this->request(['amount' => 2000]));
    }

    public function test_histories_are_paginated_and_only_include_the_current_seller(): void
    {
        foreach ([['seller_id' => $this->seller->id, 'amount' => 4000], ['seller_id' => 999, 'amount' => 9000]] as $row) DB::table('payments')->insert($row + ['payment_method' => 'bank', 'created_at' => now()]);
        DB::table('commission_histories')->insert([
            ['seller_id' => $this->seller->id, 'admin_commission' => 200, 'seller_earning' => 1800, 'created_at' => now()],
            ['seller_id' => 999, 'admin_commission' => 900, 'seller_earning' => 8100, 'created_at' => now()],
        ]);
        $controller = new ShopController;
        $payments = $controller->payment_histories()->toResponse($this->request())->getData(true);
        $this->assertSame(1, $payments['meta']['total']);
        $this->assertCount(1, $payments['data']);
        $commission = $controller->collection_histories()->toResponse($this->request())->getData(true);
        $this->assertSame(1, $commission['meta']['total']);
        $this->assertStringContainsString('200', $commission['data'][0]['admin_commission_formatted']);
    }

    public function test_another_sellers_image_cannot_be_used_as_a_banner(): void
    {
        DB::table('uploads')->insert(['id' => 99, 'user_id' => 999, 'type' => 'image']);
        $this->expectException(ValidationException::class);
        (new SettingsController)->updateBanner($this->request(['top_banner_image' => 99]));
    }

    public function test_password_change_preserves_the_current_api_token_only(): void
    {
        $current = $this->seller->createToken('current');
        $this->seller->createToken('other');
        $this->seller->withAccessToken($current->accessToken);
        (new SettingsController)->updateProfile($this->request(['current_password' => 'Original123!', 'new_password' => 'Changed123!', 'confirm_password' => 'Changed123!']));
        $this->assertSame([$current->accessToken->id], DB::table('personal_access_tokens')->pluck('id')->all());
    }

    public function test_populated_product_lists_pass_models_to_food_availability(): void
    {
        $items = [];
        foreach (['product', 'food'] as $index => $type) {
            $product = new \App\Models\Product;
            $product->id = 30 + $index; $product->name = 'Example'; $product->listing_type = $type;
            $product->published = 1; $product->approved = 1; $product->unit_price = 2500;
            $product->food_meta = ['manual_override' => 'auto', 'availability_mode' => 'always'];
            $product->setRelation('stocks', collect([new \App\Models\ProductStock(['qty' => 7])]));
            $product->setRelation('main_category', null);
            $items[] = $product;
        }
        $response = (new \App\Http\Resources\V2\Seller\ProductCollection(collect($items)))->toResponse($this->request())->getData(true);
        $this->assertCount(2, $response['data']);
        $this->assertNull($response['data'][0]['food_availability']);
        $this->assertTrue($response['data'][1]['food_availability']['is_available']);
        $this->assertSame(7, $response['data'][0]['current_stock']);
    }

    public function test_multipart_image_upload_returns_a_persisted_owned_image(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('product.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/lXcAAAAASUVORK5CYII='));
        $request = Request::create('/api/v2/seller/file/upload', 'POST', [], [], ['aiz_file' => $file]);
        $request->setUserResolver(fn () => $this->seller);
        $response = (new \App\Http\Controllers\Api\V2\Seller\SellerFileUploadController)->upload($request)->getData(true);
        $this->assertTrue($response['result']);
        $this->assertNotEmpty($response['id']);
        $this->assertNotEmpty($response['url']);
        $upload = \App\Models\Upload::findOrFail($response['id']);
        $this->assertEquals($this->seller->id, $upload->user_id);
        \Illuminate\Support\Facades\Storage::disk('local')->assertExists($upload->file_name);
    }

    public function test_upload_uses_the_configured_cloud_disk_without_local_staging(): void
    {
        \Illuminate\Support\Facades\Storage::fake('aws');
        config(['filesystems.default' => 'aws']);
        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('logo.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/lXcAAAAASUVORK5CYII='));
        $request = Request::create('/', 'POST', [], [], ['aiz_file' => $file]);
        $request->setUserResolver(fn () => $this->seller);
        $response = (new \App\Http\Controllers\Api\V2\Seller\SellerFileUploadController)->upload($request)->getData(true);
        $this->assertTrue($response['result']);
        $upload = \App\Models\Upload::findOrFail($response['id']);
        \Illuminate\Support\Facades\Storage::disk('aws')->assertExists($upload->file_name);
    }

    public function test_failed_storage_write_returns_a_clear_error_without_a_database_upload(): void
    {
        $disk = \Mockery::mock(\Illuminate\Filesystem\FilesystemAdapter::class);
        $disk->shouldReceive('put')->once()->andReturn(false);
        \Illuminate\Support\Facades\Storage::shouldReceive('disk')->with('local')->andReturn($disk);
        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('photo.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/lXcAAAAASUVORK5CYII='));
        $request = Request::create('/', 'POST', [], [], ['aiz_file' => $file]);
        $request->setUserResolver(fn () => $this->seller);
        $response = (new \App\Http\Controllers\Api\V2\Seller\SellerFileUploadController)->upload($request);
        $this->assertSame(503, $response->status());
        $this->assertSame('upload_unavailable', $response->getData(true)['code']);
        $this->assertSame(0, DB::table('uploads')->count());
    }

    public function test_customer_cannot_use_vendor_settings(): void
    {
        $this->seller->user_type = 'customer';
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        (new SettingsController)->updateShop($this->request(['name' => 'Other']));
    }
}
