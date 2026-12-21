<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CustomerAccountTest extends TestCase
{
    private User $customer;
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'account_test', 'database.connections.account_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''], 'app.system_key' => 'test-key', 'paystack.secretKey' => 'test-secret', 'app.customer_url' => 'http://localhost:5100']);
        Cache::flush(); Notification::fake(); Http::preventStrayRequests();
        Schema::create('users', function (Blueprint $table) {
            $table->id(); $table->string('name'); $table->string('email')->nullable(); $table->string('phone')->nullable(); $table->string('password');
            $table->string('user_type')->default('customer'); $table->boolean('banned')->default(false); $table->decimal('balance', 12, 2)->default(10000);
            $table->timestamp('email_verified_at')->nullable(); $table->string('verification_code')->nullable(); $table->string('avatar')->nullable(); $table->integer('avatar_original')->nullable(); $table->timestamps();
        });
        Schema::create('personal_access_tokens', function (Blueprint $table) { $table->id(); $table->morphs('tokenable'); $table->string('name'); $table->string('token', 64); $table->text('abilities')->nullable(); $table->timestamp('last_used_at')->nullable(); $table->timestamp('expires_at')->nullable(); $table->timestamps(); });
        foreach (['translations', 'app_translations'] as $name) Schema::create($name, function (Blueprint $table) { $table->id(); $table->string('lang'); $table->string('lang_key'); $table->text('lang_value'); $table->timestamps(); });
        Schema::create('uploads', function (Blueprint $table) { $table->id(); $table->string('external_link')->nullable(); $table->string('file_name')->nullable(); $table->softDeletes(); });
        Schema::create('shops', function (Blueprint $table) { $table->id(); $table->integer('user_id'); $table->string('name'); $table->string('slug'); $table->integer('logo')->nullable(); $table->decimal('rating', 5, 2)->default(4); $table->integer('num_of_reviews')->default(0); $table->boolean('verification_status')->default(1); $table->integer('school_id')->nullable(); $table->timestamps(); });
        Schema::create('schools', function (Blueprint $table) { $table->id(); $table->string('name'); $table->string('code')->nullable(); });
        Schema::create('products', function (Blueprint $table) { $table->id(); $table->integer('user_id'); $table->string('name'); $table->string('slug'); $table->integer('thumbnail_img')->nullable(); $table->integer('published')->default(1); $table->integer('approved')->default(1); $table->integer('auction_product')->default(0); $table->integer('wholesale_product')->default(0); $table->string('added_by')->default('admin'); $table->decimal('unit_price', 12, 2)->default(2000); $table->decimal('rating', 5, 2)->default(4); $table->string('choice_options')->nullable(); $table->string('colors')->nullable(); $table->integer('digital')->default(0); $table->timestamps(); });
        Schema::create('product_translations', function (Blueprint $table) { $table->id(); $table->integer('product_id'); $table->string('lang'); $table->string('name'); });
        Schema::create('product_stocks', function (Blueprint $table) { $table->id(); $table->integer('product_id'); $table->integer('qty')->default(7); });
        Schema::create('product_taxes', function (Blueprint $table) { $table->id(); $table->integer('product_id'); });
        Schema::create('reviews', function (Blueprint $table) { $table->id(); $table->integer('product_id'); $table->integer('user_id'); $table->integer('rating'); $table->text('comment'); $table->text('photos')->nullable(); $table->integer('viewed')->default(0); $table->integer('status')->default(1); $table->timestamps(); });
        Schema::create('orders', function (Blueprint $table) { $table->id(); $table->integer('user_id'); $table->integer('seller_id')->default(999); $table->string('code'); $table->string('shipping_address')->nullable(); $table->string('shipping_type')->default('home_delivery'); $table->string('payment_type')->default('paystack'); $table->string('payment_status')->default('unpaid'); $table->string('delivery_status')->default('pending'); $table->decimal('grand_total', 12, 2)->default(2000); $table->decimal('coupon_discount', 12, 2)->default(0); $table->integer('date')->default(1796990400); $table->string('delivered_date')->nullable(); $table->string('payment_details')->nullable(); $table->integer('commission_calculated')->default(0); $table->integer('notified')->default(1); $table->timestamps(); });
        Schema::create('order_details', function (Blueprint $table) { $table->id(); $table->integer('seller_id')->nullable(); $table->integer('order_id'); $table->integer('product_id')->nullable(); $table->integer('quantity')->default(2); $table->decimal('price', 12, 2)->default(2000); $table->decimal('tax', 12, 2)->default(0); $table->decimal('shipping_cost', 12, 2)->default(0); $table->string('variation')->default(''); $table->string('payment_status')->default('unpaid'); $table->string('delivery_status')->default('pending'); $table->timestamps(); });
        foreach (['carts', 'wishlists'] as $name) Schema::create($name, function (Blueprint $table) { $table->id(); $table->integer('user_id'); $table->integer('product_id')->nullable(); $table->timestamps(); });
        Schema::create('follow_sellers', function (Blueprint $table) { $table->integer('user_id'); $table->integer('shop_id'); });
        Schema::create('wallets', function (Blueprint $table) { $table->id(); $table->integer('user_id'); $table->decimal('amount', 12, 2); $table->string('payment_method'); $table->text('payment_details')->nullable(); $table->integer('offline_payment')->default(0); $table->integer('approval')->default(1); $table->timestamps(); });
        Schema::create('notifications', function (Blueprint $table) { $table->uuid('id')->primary(); $table->string('type'); $table->morphs('notifiable'); $table->text('data'); $table->integer('notification_type_id')->nullable(); $table->timestamp('read_at')->nullable(); $table->timestamps(); });
        Schema::create('notification_types', function (Blueprint $table) { $table->id(); $table->string('type'); $table->text('default_text'); $table->integer('image')->nullable(); });
        Schema::create('notification_type_translations', function (Blueprint $table) { $table->id(); $table->integer('notification_type_id'); $table->string('lang'); $table->text('default_text'); });
        Schema::create('tickets', function (Blueprint $table) { $table->id(); $table->bigInteger('code'); $table->integer('user_id'); $table->string('subject'); $table->text('details'); $table->string('status'); $table->integer('viewed'); $table->integer('client_viewed'); $table->timestamps(); });
        Schema::create('ticket_replies', function (Blueprint $table) { $table->id(); $table->integer('ticket_id'); $table->integer('user_id'); $table->text('reply'); $table->timestamps(); });
        foreach (['countries', 'states', 'cities', 'areas'] as $name) Schema::create($name, function (Blueprint $table) use ($name) { $table->id(); $table->string('name'); $table->integer('status')->default(1); if ($name === 'states' || $name === 'cities') $table->integer('country_id'); if ($name === 'cities') $table->integer('state_id'); if ($name === 'areas') $table->integer('city_id'); });
        Schema::create('addresses', function (Blueprint $table) { $table->id(); $table->integer('user_id'); $table->string('address'); $table->integer('country_id'); $table->integer('state_id'); $table->integer('city_id'); $table->integer('area_id')->nullable(); $table->string('postal_code')->nullable(); $table->string('phone'); $table->integer('set_default')->default(0); $table->integer('set_billing')->default(0); $table->timestamps(); });
        Schema::create('payment_methods', function (Blueprint $table) { $table->id(); $table->string('name'); $table->integer('active'); $table->string('addon_identifier')->nullable(); });
        DB::table('payment_methods')->insert(['name' => 'paystack', 'active' => 1]);
        Schema::create('addons', function (Blueprint $table) { $table->id(); $table->string('unique_identifier'); $table->integer('activated'); });
        Schema::create('coupons', function (Blueprint $table) { $table->id(); $table->integer('user_id'); $table->string('code'); $table->string('type'); $table->text('details'); $table->integer('start_date'); $table->integer('end_date'); $table->integer('discount'); $table->string('discount_type'); $table->timestamps(); });
        Schema::table('products', function (Blueprint $table) { $table->string('listing_type')->nullable(); $table->json('food_meta')->nullable(); $table->integer('school_id')->nullable(); $table->integer('category_id')->nullable(); $table->integer('featured')->default(0); $table->integer('todays_deal')->default(0); $table->integer('num_of_sale')->default(0); $table->string('tags')->nullable(); $table->string('photos')->nullable(); $table->string('video_link')->nullable(); });
        Schema::table('shops', function (Blueprint $table) { $table->string('business_category')->default('food'); $table->text('business_info')->nullable(); $table->string('sliders')->nullable(); $table->string('phone')->nullable(); $table->decimal('shipping_cost', 12, 2)->default(500); $table->integer('cash_on_delivery_status')->default(1); });
        Schema::table('product_stocks', function (Blueprint $table) { $table->decimal('price', 12, 2)->default(2000); $table->string('variant')->default(''); $table->timestamps(); });
        Schema::table('orders', function (Blueprint $table) { $table->integer('assign_delivery_boy')->nullable(); $table->integer('combined_order_id')->nullable(); $table->text('billing_address')->nullable(); $table->string('order_from')->nullable(); $table->text('additional_info')->nullable(); });
        Schema::table('carts', function (Blueprint $table) { $table->integer('owner_id')->nullable(); $table->integer('quantity')->default(1); $table->string('variation')->nullable(); $table->decimal('price', 12, 2)->default(0); $table->decimal('tax', 12, 2)->default(0); $table->decimal('shipping_cost', 12, 2)->default(0); $table->decimal('discount', 12, 2)->default(0); $table->integer('status')->default(1); });
        Schema::table('order_details', function (Blueprint $table) { $table->integer('reviewed')->default(0); $table->string('shipping_type')->nullable(); });
        Schema::create('combined_orders', function (Blueprint $table) { $table->id(); $table->integer('user_id'); $table->text('shipping_address'); $table->decimal('grand_total', 12, 2)->default(0); $table->timestamps(); });
        Schema::create('categories', function (Blueprint $table) { $table->id(); $table->string('name'); $table->string('slug'); $table->string('listing_type')->default('product'); $table->integer('parent_id')->default(0); $table->integer('digital')->default(0); });
        Schema::create('searches', function (Blueprint $table) { $table->id(); $table->string('query'); $table->string('listing_type')->nullable(); $table->integer('school_id')->nullable(); $table->integer('count'); $table->timestamps(); });
        (require database_path('migrations/2026_12_12_000001_add_food_customer_checkout_fields.php'))->up();
        Cache::put('business_settings', collect(array_map(fn ($type, $value) => (object) compact('type', 'value'), ['paystack', 'decimal_separator', 'no_of_decimals', 'symbol_format', 'vendor_system_activation', 'cash_payment', 'wallet_system'], [1, 1, 2, 1, 0, 1, 1])));
        $this->withSession(['currency_symbol' => '₦']);
        $this->customer = new User; $this->customer->name = 'Customer'; $this->customer->email = 'customer@example.com'; $this->customer->password = Hash::make('Original123!'); $this->customer->user_type = 'customer'; $this->customer->email_verified_at = now(); $this->customer->save();
        $this->token = $this->customer->createToken('customer')->plainTextToken;
        $this->withHeader('System-Key', 'test-key')->withToken($this->token);
    }

    public function test_draft_and_recipient_migration_preserves_existing_address_and_allows_uncategorized_draft(): void
    {
        $migration = require database_path('migrations/2026_12_21_000001_support_product_drafts_and_address_recipients.php');
        $migration->up();
        $id = $this->product();
        DB::table('products')->where('id', $id)->update(['category_id' => null, 'published' => 0]);
        $this->assertNull(DB::table('products')->where('id', $id)->value('category_id'));
        $this->assertTrue(Schema::hasColumn('addresses', 'recipient_name'));
        $this->expectException(\RuntimeException::class);
        $migration->down();
    }

    public function test_stuqet_catalog_resolves_category_and_shop_slugs_rating_and_facets_without_food(): void
    {
        Schema::table('products', function (Blueprint $t) { $t->integer('brand_id')->nullable(); $t->decimal('discount')->default(0); $t->string('discount_type')->default('amount'); $t->integer('discount_start_date')->nullable(); $t->integer('discount_end_date')->nullable(); });
        Schema::create('product_categories', function (Blueprint $t) { $t->integer('product_id'); $t->integer('category_id'); });
        Schema::create('category_translations', function (Blueprint $t) { $t->id(); $t->integer('category_id'); $t->string('lang'); $t->string('name'); });
        Schema::create('brands', function (Blueprint $t) { $t->id(); $t->string('slug'); $t->string('name'); });
        Schema::create('brand_translations', function (Blueprint $t) { $t->id(); $t->integer('brand_id'); $t->string('lang'); $t->string('name'); });
        DB::table('brands')->insert(['id' => 1, 'name' => 'Campus Tech', 'slug' => 'campus-tech']);
        DB::table('categories')->insert([['id' => 1, 'name' => 'Phones', 'slug' => 'Phones-Hash', 'listing_type' => 'product'], ['id' => 2, 'name' => 'Food', 'slug' => 'food', 'listing_type' => 'food']]);
        $first = $this->product(); $second = $this->product(); $food = $this->food();
        DB::table('products')->where('id', $first)->update(['name' => 'Student Phone', 'slug' => 'student-phone', 'listing_type' => 'product', 'category_id' => 1, 'rating' => 4.5, 'brand_id' => 1]);
        DB::table('products')->where('id', $second)->update(['listing_type' => 'product', 'category_id' => 1, 'rating' => 0]);
        DB::table('products')->where('id', $food)->update(['category_id' => 2]);
        $this->getJson('/api/v2/products/search?listing_type=product&categories=Phones-Hash&rating=4')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $first);
        $this->getJson('/api/v2/products/search?listing_type=product&shops=kitchen-2')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v2/filter/facets?listing_type=product&category=Phones-Hash')->assertOk()->assertJsonPath('brands.0.value', 'campus-tech')->assertJsonPath('brands.0.count', 1);
        $this->getJson('/api/v2/categories?listing_type=product')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.products_count', 2);
        Schema::create('flash_deals', function (Blueprint $t) { $t->id(); $t->integer('status'); $t->integer('start_date'); $t->integer('end_date'); });
        Schema::create('flash_deal_products', function (Blueprint $t) { $t->id(); $t->integer('flash_deal_id'); $t->integer('product_id'); $t->decimal('discount')->default(0); });
        DB::table('flash_deals')->insert(['id' => 1, 'status' => 1, 'start_date' => time() - 60, 'end_date' => time() + 600]);
        DB::table('flash_deal_products')->insert(['flash_deal_id' => 1, 'product_id' => $first]);
        DB::table('products')->where('id', $first)->update(['todays_deal' => 1, 'discount' => 100, 'discount_start_date' => time() - 60, 'discount_end_date' => time() + 600]);
        foreach (['todays-deals', 'flash-deals'] as $collection) {
            $this->getJson('/api/v2/products/search?listing_type=product&collection='.$collection)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $first)->assertJsonPath('data.0.has_discount', true);
        }
        DB::table('products')->where('id', $first)->update(['discount_end_date' => time() - 1]);
        $this->getJson('/api/v2/products/search?listing_type=product&collection=flash-deals')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_food_cart_and_checkout_select_food_shop_when_owner_also_has_original_product_shop(): void
    {
        $food = $this->food();
        $owner = DB::table('products')->where('id', $food)->value('user_id');
        DB::table('shops')->where('user_id', $owner)->update(['business_category' => 'product', 'name' => 'Original product shop', 'shipping_cost' => 9000]);
        DB::table('shops')->insert(['user_id' => $owner, 'business_category' => 'food', 'name' => 'New food shop', 'slug' => 'new-food', 'phone' => '2348031230142', 'shipping_cost' => 500]);
        $this->postJson('/api/v2/carts/add', ['id' => $food, 'quantity' => 1, 'size' => 'Large'])->assertOk()->assertJsonPath('food_cart.groups.0.vendor.name', 'New food shop')->assertJsonPath('food_cart.groups.0.deliveryFee', 500);
        $this->getJson('/api/v2/checkout/preview?delivery_option=pickup')->assertOk()->assertJsonPath('vendor.name', 'New food shop');
    }

    public function test_stuqet_can_recover_old_food_cart_lines_without_breaking_stufood(): void
    {
        $food = $this->food();
        $this->postJson('/api/v2/carts/add', ['id' => $food, 'quantity' => 1, 'size' => 'Large'])->assertOk();
        $this->postJson('/api/v2/carts?listing_type=product')->assertOk()->assertJsonCount(0, 'data')->assertJsonCount(1, 'excluded_food_ids');
        $this->postJson('/api/v2/cart-summary?listing_type=product')->assertOk()->assertJsonPath('grand_total_value', 0);
        $this->postJson('/api/v2/carts/add?listing_type=product', ['id' => $food, 'quantity' => 1])->assertUnprocessable()->assertJsonPath('code', 'product_only');
        $line = DB::table('carts')->value('id');
        $this->deleteJson('/api/v2/carts/'.$line)->assertOk();
        $this->assertSame(0, DB::table('carts')->count());
    }

    private function product(): int
    {
        $id = DB::table('products')->insertGetId(['user_id' => $this->customer->id, 'name' => 'Notebook', 'slug' => 'notebook']);
        DB::table('product_stocks')->insert(['product_id' => $id]); return $id;
    }

    private function order(array $data = []): int
    {
        $id = DB::table('orders')->insertGetId(array_merge(['user_id' => $this->customer->id, 'code' => 'ORDER-'.random_int(100,999), 'created_at' => now(), 'updated_at' => now()], $data));
        DB::table('order_details')->insert(['order_id' => $id, 'product_id' => $this->product(), 'delivery_status' => $data['delivery_status'] ?? 'pending', 'created_at' => now(), 'updated_at' => now()]); return $id;
    }

    private function food(int $vendor = 2): int
    {
        if (!DB::table('users')->where('id', $vendor)->exists()) DB::table('users')->insert(['id' => $vendor, 'name' => 'Kitchen owner', 'user_type' => 'seller', 'password' => Hash::make('Kitchen123!')]);
        if (!DB::table('shops')->where('user_id', $vendor)->exists()) DB::table('shops')->insert(['user_id' => $vendor, 'name' => 'Kitchen', 'slug' => 'kitchen-'.$vendor, 'business_category' => 'food']);
        $id = DB::table('products')->insertGetId(['user_id' => $vendor, 'name' => 'Jollof', 'slug' => 'jollof-'.random_int(1000,999999), 'listing_type' => 'food', 'food_meta' => json_encode(['stock_mode' => 'limited', 'delivery_options' => ['delivery','pickup'], 'sizes' => [['name' => 'Large', 'price' => 3500]], 'addons' => [['name' => 'Chicken', 'price' => 1000]]])]);
        DB::table('product_stocks')->insert(['product_id' => $id, 'qty' => 20]); return $id;
    }

    public function test_stufood_reuses_profile_locations_saved_address_and_existing_paystack_flow(): void
    {
        DB::table('countries')->insert(['id' => 41, 'name' => 'Nigeria']);
        DB::table('states')->insert(['id' => 51, 'name' => 'Lagos', 'country_id' => 41]);
        DB::table('cities')->insert(['id' => 61, 'name' => 'Yaba', 'country_id' => 41, 'state_id' => 51]);
        $this->getJson('/api/v2/countries')->assertOk()->assertJsonPath('data.0.id', 41);
        $this->getJson('/api/v2/states-by-country/41')->assertOk()->assertJsonPath('data.0.id', 51);
        $this->getJson('/api/v2/cities-by-state/51')->assertOk()->assertJsonPath('data.0.id', 61);
        $saved = $this->postJson('/api/v2/user/shipping/create', [
            'label' => 'Campus', 'address' => 'Main gate', 'phone' => '+2348031234567',
            'country_id' => 41, 'state_id' => 51, 'city_id' => 61,
        ])->assertOk()->assertJsonPath('result', true)->json('id');
        $this->getJson('/api/v2/user/shipping/address')->assertOk()->assertJsonPath('data.0.country_id', 41)->assertJsonPath('data.0.city_name', 'Yaba');
        $id = $this->food();
        $this->postJson('/api/v2/carts/add', ['id' => $id, 'quantity' => 1, 'size' => 'Large'])->assertOk();
        // The existing redirect integration only needs its server secret, not a new mobile key.
        config(['paystack.secretKey' => 'existing-test-secret', 'paystack.publicKey' => null]);
        $this->getJson('/api/v2/payment-types')->assertOk()->assertJsonPath('0.payment_type', 'paystack');
        $preview = $this->getJson('/api/v2/checkout/preview?delivery_option=delivery&address_id='.$saved)
            ->assertOk()->assertJsonPath('address.countryId', 41)->assertJsonPath('address.stateId', 51)
            ->assertJsonPath('address.cityId', 61)->assertJsonPath('address.country', 'Nigeria')->assertJsonPath('address.city', 'Yaba');
        $this->assertContains('paystack', $preview->json('payment_methods'));
        $order = $this->postJson('/api/v2/order/store', ['payment_type' => 'paystack', 'delivery_option' => 'delivery', 'address_id' => $saved])
            ->assertCreated()->assertJsonPath('payment.required', true)->json('order_ids.0');
        $shipping = json_decode(DB::table('orders')->where('id', $order)->value('shipping_address'), true);
        $this->assertSame('Nigeria', $shipping['country']);
        $this->assertSame('Lagos', $shipping['state']);
        $this->assertSame('Yaba', $shipping['city']);
        $this->assertSame('Customer', $shipping['name']);
        Http::fake(['api.paystack.co/transaction/initialize' => Http::response([
            'status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.com/existing-flow'],
        ])]);
        $this->postJson('/api/v2/order/pay', ['order_id' => $order, 'payment_type' => 'paystack'])
            ->assertOk()->assertJsonPath('redirect_url', 'https://checkout.paystack.com/existing-flow');
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer existing-test-secret')
            && $request['currency'] === 'NGN' && (int) $request['amount'] === 400000);
    }

    public function test_payment_discovery_and_checkout_do_not_offer_an_unconfigured_gateway(): void
    {
        config(['paystack.secretKey' => null]);
        $this->getJson('/api/v2/payment-types')->assertOk()->assertExactJson([]);
    }

    public function test_unverified_customers_can_browse_but_cannot_place_orders(): void
    {
        $this->customer->email_verified_at = null; $this->customer->save();
        $this->getJson('/api/v2/products/search?listing_type=food')->assertOk();
        $this->postJson('/api/v2/order/store', ['payment_type' => 'cash_on_delivery', 'delivery_option' => 'pickup'])
            ->assertForbidden()->assertJsonPath('code', 'email_verification_required');
        $this->assertSame(0, DB::table('orders')->count());
    }

    public function test_food_cart_summary_returns_a_stable_error_instead_of_using_stock_variants(): void
    {
        $id = $this->food();
        $this->postJson('/api/v2/carts/add', ['id' => $id, 'quantity' => 2, 'size' => 'Large', 'addons' => ['Chicken'], 'delivery_option' => 'pickup'])->assertOk();
        $this->postJson('/api/v2/cart-summary')->assertStatus(422)->assertJsonPath('code', 'use_food_cart');
        $this->getJson('/api/v2/carts')->assertOk()->assertJsonPath('food_cart.count', 2);
    }

    public function test_product_summary_and_missing_stock_helpers_remain_safe(): void
    {
        $id = $this->product();
        DB::table('carts')->insert(['user_id' => $this->customer->id, 'product_id' => $id, 'quantity' => 2, 'variation' => '']);
        $this->postJson('/api/v2/cart-summary')->assertOk()->assertJsonPath('grand_total_value', 4000);
        $product = \App\Models\Product::findOrFail($id);
        $product->wholesale_product = 1;
        foreach (['cart_product_price', 'cart_product_tax', 'cart_product_gst'] as $helper) {
            $this->assertEquals(0, $helper(['variation' => 'missing', 'quantity' => 1], $product, false));
        }
        DB::table('product_stocks')->where('product_id', $id)->delete();
        $this->postJson('/api/v2/cart-summary')->assertOk()->assertJsonPath('grand_total_value', 0);
    }

    public function test_food_payment_methods_respect_gateway_wallet_and_global_cash_configuration(): void
    {
        $id = $this->food();
        $this->postJson('/api/v2/carts/add', ['id' => $id, 'quantity' => 1, 'size' => 'Large'])->assertOk();
        config(['paystack.secretKey' => null, 'paystack.publicKey' => null]);
        $this->getJson('/api/v2/checkout/preview?delivery_option=pickup')->assertOk()->assertJsonPath('payment_methods', ['wallet', 'cash_on_delivery']);
        Cache::put('business_settings', collect([(object) ['type' => 'wallet_system', 'value' => 0], (object) ['type' => 'cash_payment', 'value' => 0]]));
        $this->getJson('/api/v2/checkout/preview?delivery_option=pickup')->assertOk()->assertJsonPath('payment_methods', []);
        foreach (['paystack', 'wallet', 'cash_on_delivery'] as $method) {
            $this->postJson('/api/v2/order/store', ['payment_type' => $method, 'delivery_option' => 'pickup'])->assertStatus(422);
        }
        $this->assertSame(0, DB::table('orders')->count());
        $this->assertSame(1, DB::table('carts')->count());
    }

    public function test_shop_media_is_null_or_empty_when_absent_or_missing_on_disk(): void
    {
        $this->food();
        DB::table('uploads')->insert(['id' => 99, 'file_name' => 'uploads/does-not-exist.jpg']);
        DB::table('shops')->update(['logo' => 99, 'sliders' => ',99,99999,']);
        $shop = DB::table('shops')->first();
        $this->getJson('/api/v2/shops/details/'.$shop->id)->assertOk()->assertJsonPath('data.logo', null)->assertJsonPath('data.sliders', []);
    }

    public function test_food_search_suggestions_exclude_short_and_non_food_queries(): void
    {
        $this->food();
        DB::table('searches')->insert([
            ['query' => 'Jollof', 'count' => 4, 'listing_type' => 'food'],
            ['query' => 'Laptop', 'count' => 99, 'listing_type' => 'product'],
            ['query' => 'a', 'count' => 100, 'listing_type' => 'food'],
        ]);
        $this->getJson('/api/v2/get-search-suggestions?listing_type=food')->assertOk()->assertJsonCount(1)->assertJsonPath('0.query', 'Jollof');
    }

    public function test_food_catalog_filters_before_pagination_and_public_shop_has_no_private_fields(): void
    {
        $this->product(); $first = $this->food(); $this->food(); $this->food();
        $this->getJson('/api/v2/products/search?listing_type=food&per_page=2')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.total', 3)->assertJsonPath('data.0.listing_type', 'food');
        $this->getJson('/api/v2/products/search?listing_type=food&per_page=2&page=2')->assertJsonCount(1, 'data');
        $this->getJson('/api/v2/products/search?listing_type=food&delivery_option=dine_in')->assertJsonCount(0, 'data');
        $shop = $this->getJson('/api/v2/shops/details/1')->assertOk()->assertJsonPath('data.business_category', 'food');
        foreach (['email','bank_name','bank_acc_no','admin_to_pay','sales','seller_package'] as $private) $shop->assertJsonMissingPath('data.'.$private);
    }

    public function test_food_cart_recomputes_prices_enforces_ownership_and_single_vendor(): void
    {
        $id = $this->food(); $other = $this->food(3);
        $input = ['id' => $id, 'quantity' => 2, 'size' => 'Large', 'addons' => ['Chicken'], 'user_id' => 999, 'price' => 1];
        $this->postJson('/api/v2/carts/add', $input)->assertOk()->assertJsonPath('food_cart.groups.0.items.0.unitPrice', 4500)->assertJsonPath('food_cart.groups.0.subtotal', 9000);
        $this->assertSame($this->customer->id, DB::table('carts')->value('user_id'));
        $this->postJson('/api/v2/carts/add', array_merge($input, ['size' => 'Unknown']))->assertUnprocessable();
        $this->postJson('/api/v2/carts/add', array_merge($input, ['id' => $other]))->assertStatus(409)->assertJsonPath('code', 'different_vendor');
        $this->assertSame(1, DB::table('carts')->count());
        $this->postJson('/api/v2/carts/change-quantity', ['id' => 1, 'quantity' => 3, 'note' => 'No pepper'])->assertJsonPath('food_cart.groups.0.items.0.note', 'No pepper');
        DB::table('carts')->update(['user_id' => 999]);
        $this->postJson('/api/v2/carts/change-quantity', ['id' => 1, 'quantity' => 2])->assertNotFound();
        $this->deleteJson('/api/v2/carts/1')->assertNotFound();
    }

    public function test_food_checkout_copies_selections_and_reserves_stock_atomically(): void
    {
        $id = $this->food();
        $this->postJson('/api/v2/carts/add', ['id' => $id, 'quantity' => 2, 'size' => 'Large', 'addons' => ['Chicken']])->assertOk();
        $this->getJson('/api/v2/checkout/preview?delivery_option=pickup')->assertOk()->assertJsonPath('total', 9000)->assertJsonPath('deliveryFee', 0);
        $response = $this->postJson('/api/v2/order/store', ['payment_type' => 'cash_on_delivery', 'delivery_option' => 'pickup', 'note' => 'Collect at gate'])->assertCreated();
        $order = $response->json('order_ids.0');
        $this->assertEquals(9000, DB::table('orders')->where('id', $order)->value('grand_total'));
        $this->assertSame(18, DB::table('product_stocks')->where('product_id', $id)->value('qty'));
        $this->assertSame('Large', json_decode(DB::table('order_details')->where('order_id', $order)->value('food_selection'), true)['size']);
        $this->getJson('/api/v2/orders/'.$order.'/payment-status')->assertJsonPath('payment_status', 'unpaid');
        $this->postJson('/api/v2/order/cancel/'.$order)->assertJsonPath('result', true);
        $this->assertSame(20, DB::table('product_stocks')->where('product_id', $id)->value('qty'));
    }

    public function test_guest_cart_and_client_payment_success_are_rejected(): void
    {
        $this->withToken('invalid')->postJson('/api/v2/carts', ['user_id' => $this->customer->id])->assertUnauthorized();
        $this->postJson('/api/v2/paystack/success', ['payment_type' => 'wallet_payment', 'amount' => 100000, 'user_id' => $this->customer->id])->assertStatus(410);
        $this->getJson('/api/v2/missing-route')->assertNotFound();
    }

    public function test_dashboard_and_purchase_history_include_owned_items_and_filter_states(): void
    {
        $id = $this->order(); $this->order(['user_id' => 999]); $this->order(['delivery_status' => 'picked_up']);
        $this->getJson('/api/v2/profile/counters')->assertOk()->assertJsonPath('order_count', 2)->assertJsonPath('unread_notifications', 0);
        $this->getJson('/api/v2/purchase-history')->assertOk()->assertJsonPath('meta.total', 2)->assertJsonPath('data.0.items.0.product_name', 'Notebook');
        $this->getJson('/api/v2/purchase-history?delivery_status=on_the_way')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v2/purchase-history-details/'.$id)->assertOk()->assertJsonPath('data.0.items.0.quantity', 2);
        $this->getJson('/api/v2/purchase-history-items/999')->assertNotFound();
    }

    public function test_wishlist_following_and_coupon_lists_return_real_saved_records(): void
    {
        $product = $this->product();
        $this->getJson('/api/v2/wishlists-add-product/notebook')->assertOk();
        $this->getJson('/api/v2/wishlists')->assertOk()->assertJsonPath('data.0.product.id', $product)->assertJsonPath('data.0.product.in_stock', true);
        DB::table('shops')->insert(['user_id' => $this->customer->id, 'name' => 'Campus shop', 'slug' => 'campus-shop']);
        $this->getJson('/api/v2/followed-seller/store/1')->assertJsonPath('result', true)->assertJsonPath('followers', 1);
        $this->getJson('/api/v2/followed-seller/store/1')->assertJsonPath('followers', 1);
        $this->assertSame(1, DB::table('follow_sellers')->count());
        $this->getJson('/api/v2/shops/details/campus-shop')->assertOk()->assertJsonPath('data.followers', 1)->assertJsonPath('data.is_following', true);
        $this->getJson('/api/v2/followed-seller')->assertOk()->assertJsonPath('data.0.shop_name', 'Campus shop')->assertJsonPath('data.0.followers', 1);
        DB::table('users')->where('id', $this->customer->id)->update(['user_type' => 'admin']);
        DB::table('coupons')->insert(['user_id' => $this->customer->id, 'code' => 'CAMPUS10', 'type' => 'cart_base', 'details' => '{"min_buy":1000,"max_discount":500}', 'start_date' => now()->subDay()->timestamp, 'end_date' => now()->addDay()->timestamp, 'discount' => 10, 'discount_type' => 'percent']);
        $this->getJson('/api/v2/coupon-list')->assertOk()->assertJsonPath('data.0.code', 'CAMPUS10');
        $this->getJson('/api/v2/wishlists-remove-product/notebook')->assertOk();
        $this->getJson('/api/v2/followed-seller/remove/1')->assertJsonPath('result', true)->assertJsonPath('followers', 0);
        $this->getJson('/api/v2/followed-seller')->assertJsonCount(0, 'data');
    }

    public function test_addresses_validate_locations_and_reject_other_customers_changes(): void
    {
        DB::table('countries')->insert(['id' => 1, 'name' => 'Nigeria']); DB::table('states')->insert(['id' => 1, 'name' => 'Lagos', 'country_id' => 1]); DB::table('cities')->insert(['id' => 1, 'name' => 'Yaba', 'state_id' => 1, 'country_id' => 1]);
        $input = ['address' => 'Campus gate', 'phone' => '+2348031234567', 'country_id' => 1, 'state_id' => 1, 'city_id' => 1];
        $this->postJson('/api/v2/user/shipping/create', $input)->assertJsonPath('result', true);
        $this->getJson('/api/v2/user/shipping/address')->assertOk()->assertJsonPath('data.0.city_name', 'Yaba');
        $this->assertSame(1, (int) DB::table('addresses')->where('id', 1)->value('set_default'));
        $this->postJson('/api/v2/user/shipping/update', ['id' => 1] + $input)->assertJsonPath('result', true);
        $this->postJson('/api/v2/user/shipping/make_default', ['id' => 1])->assertJsonPath('result', true);
        $this->postJson('/api/v2/user/shipping/create', array_merge($input, ['city_id' => 999]))->assertUnprocessable();
        DB::table('addresses')->where('id', 1)->update(['user_id' => 999]);
        $this->postJson('/api/v2/user/shipping/update', ['id' => 1] + $input)->assertNotFound();
        $this->postJson('/api/v2/user/shipping/make_default', ['id' => 1])->assertNotFound();
    }

    public function test_reviews_are_scoped_to_delivered_products_and_can_be_submitted(): void
    {
        $this->order(['delivery_status' => 'delivered']); $this->order(['user_id' => 999, 'delivery_status' => 'delivered']);
        $this->getJson('/api/v2/reviews/mine')->assertOk()->assertJsonCount(1, 'pending')->assertJsonCount(0, 'written');
        $this->postJson('/api/v2/reviews/submit', ['product_id' => 1, 'rating' => 5, 'comment' => 'Very useful notebook.'])->assertJsonPath('result', true);
        $this->getJson('/api/v2/reviews/mine')->assertJsonCount(0, 'pending')->assertJsonPath('written.0.rating', 5);
        $this->postJson('/api/v2/reviews/submit', ['product_id' => 2, 'rating' => 5, 'comment' => 'Not my purchase.'])->assertJsonPath('result', false);
    }

    public function test_customer_support_threads_are_saved_and_private(): void
    {
        $id = $this->postJson('/api/v2/support/tickets', ['category' => 'orders', 'subject' => 'My order', 'message' => 'Please help me with this order.'])->assertCreated()->json('id');
        $this->postJson('/api/v2/support/tickets/'.$id.'/reply', ['message' => 'Here is more information.'])->assertJsonPath('result', true);
        $this->getJson('/api/v2/support/tickets')->assertJsonPath('data.0.category', 'orders');
        $this->getJson('/api/v2/support/tickets/'.$id)->assertJsonCount(2, 'data.messages');
        DB::table('tickets')->update(['user_id' => 999]);
        $this->getJson('/api/v2/support/tickets/'.$id)->assertNotFound();
        $this->postJson('/api/v2/support/tickets/'.$id.'/reply', ['message' => 'Attempted access'])->assertNotFound();
    }

    public function test_profile_saves_password_checks_current_password_and_keeps_this_session(): void
    {
        $this->postJson('/api/v2/profile/update', ['name' => 'Updated customer', 'phone' => '+2348031234567'])->assertJsonPath('result', true);
        $this->assertSame('Updated customer', $this->customer->fresh()->name);
        $payload = ['current_password' => 'wrong', 'password' => 'Changed123!', 'password_confirmation' => 'Changed123!'];
        $this->postJson('/api/v2/profile/update', $payload)->assertUnprocessable();
        $this->customer->createToken('another device');
        $this->postJson('/api/v2/profile/update', array_merge($payload, ['current_password' => 'Original123!']))->assertJsonPath('result', true);
        $this->assertTrue(Hash::check('Changed123!', $this->customer->fresh()->password));
        $this->assertSame(1, $this->customer->tokens()->count());
    }

    public function test_notifications_keep_unread_state_and_delete_only_owned_ids(): void
    {
        foreach ([['mine', $this->customer->id], ['other', 999]] as [$id, $userId]) DB::table('notifications')->insert(['id' => $id, 'type' => 'AccountUpdate', 'notifiable_type' => User::class, 'notifiable_id' => $userId, 'data' => '{"message":"Account updated"}', 'created_at' => now(), 'updated_at' => now()]);
        $this->getJson('/api/v2/all-notification')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.read_at', null);
        $this->getJson('/api/v2/profile/counters')->assertJsonPath('unread_notifications', 1);
        $this->getJson('/api/v2/notifications/mark-as-read')->assertJsonPath('result', true);
        $this->getJson('/api/v2/profile/counters')->assertJsonPath('unread_notifications', 0);
        $this->postJson('/api/v2/notifications/bulk-delete', ['notification_ids' => ['mine', 'other']])->assertJsonPath('result', true);
        $this->assertSame(['other'], DB::table('notifications')->pluck('id')->all());
        DB::table('notifications')->insert(['id' => 'mine-legacy', 'type' => 'AccountUpdate', 'notifiable_type' => User::class, 'notifiable_id' => $this->customer->id, 'data' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        $this->postJson('/api/v2/notifications/bulk-delete', ['notification_ids' => '[mine-legacy, other]'])->assertJsonPath('result', true);
        $this->assertSame(['other'], DB::table('notifications')->pluck('id')->all());
    }

    public function test_wallet_order_payment_debits_once_and_rejects_other_users_orders(): void
    {
        $id = $this->order(); $foreign = $this->order(['user_id' => 999]);
        $this->postJson('/api/v2/order/pay', ['order_id' => $foreign, 'payment_type' => 'wallet'])->assertNotFound();
        $this->postJson('/api/v2/order/pay', ['order_id' => $id, 'payment_type' => 'wallet'])->assertJsonPath('result', true);
        $this->assertEquals(8000, $this->customer->fresh()->balance);
        $this->assertSame('paid', DB::table('order_details')->where('order_id', $id)->value('payment_status'));
        $this->getJson('/api/v2/wallet/history')->assertOk()->assertJsonPath('data.0.type', 'debit');
        $this->getJson('/api/v2/wallet/balance')->assertOk()->assertJsonPath('balance', '₦8,000.00');
        $this->postJson('/api/v2/order/pay', ['order_id' => $id, 'payment_type' => 'wallet'])->assertUnprocessable();
        $this->assertEquals(8000, $this->customer->fresh()->balance);
    }

    public function test_insufficient_wallet_balance_and_foreign_order_actions_are_rejected(): void
    {
        $id = $this->order(['grand_total' => 20000]);
        $foreign = $this->order(['user_id' => 999]);
        $this->postJson('/api/v2/order/pay', ['order_id' => $id, 'payment_type' => 'wallet'])->assertUnprocessable();
        $this->assertEquals(10000, $this->customer->fresh()->balance);
        $this->getJson('/api/v2/purchase-history-details/'.$foreign)->assertNotFound();
        $this->getJson('/api/v2/re-order/'.$foreign)->assertNotFound();
        $this->postJson('/api/v2/refund-request/send', ['id' => DB::table('order_details')->where('order_id', $foreign)->value('id'), 'reason' => 'Wrong account'])->assertNotFound();
    }

    public function test_payment_amount_mismatches_and_unsigned_webhooks_do_not_credit_wallets(): void
    {
        $intent = null;
        Http::fake(function ($request) use (&$intent) {
            if (str_ends_with($request->url(), '/initialize')) { $intent = json_decode($request['metadata'], true); return Http::response(['status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.com/test']]); }
            return Http::response(['status' => true, 'data' => ['status' => 'success', 'reference' => $intent['stuqet_customer']['reference'], 'amount' => 1, 'currency' => 'NGN', 'metadata' => $intent]]);
        });
        $this->postJson('/api/v2/wallet/recharge', ['amount' => 500, 'payment_type' => 'paystack'])->assertOk();
        $this->getJson('/api/v2/customer-payments/paystack/callback?reference='.$intent['stuqet_customer']['reference'])->assertUnprocessable();
        $this->postJson('/api/v2/customer-payments/paystack/webhook', ['event' => 'charge.success', 'data' => ['reference' => $intent['stuqet_customer']['reference'], 'metadata' => $intent]])->assertForbidden();
        $this->assertEquals(10000, $this->customer->fresh()->balance);
        $this->assertSame(0, DB::table('wallets')->count());
    }

    public function test_paystack_recharge_verifies_server_amount_and_is_idempotent(): void
    {
        $intent = null;
        Http::fake(function ($request) use (&$intent) {
            if (str_ends_with($request->url(), '/initialize')) { $intent = json_decode($request['metadata'], true); return Http::response(['status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.com/test']]); }
            return Http::response(['status' => true, 'data' => ['status' => 'success', 'reference' => $intent['stuqet_customer']['reference'], 'amount' => 50000, 'currency' => 'NGN', 'metadata' => $intent]]);
        });
        $this->postJson('/api/v2/wallet/recharge', ['amount' => 500, 'payment_type' => 'paystack', 'user_id' => 999])->assertJsonPath('redirect_url', 'https://checkout.paystack.com/test');
        $this->assertEquals(10000, $this->customer->fresh()->balance);
        $reference = $intent['stuqet_customer']['reference'];
        $this->get('/api/v2/customer-payments/paystack/callback?reference='.$reference)->assertRedirect('http://localhost:5100/account/wallet?payment=success');
        $this->get('/api/v2/customer-payments/paystack/callback?reference='.$reference)->assertRedirect();
        $body = json_encode(['event' => 'charge.success', 'data' => ['reference' => $reference, 'metadata' => $intent]]);
        $this->call('POST', '/api/v2/customer-payments/paystack/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_PAYSTACK_SIGNATURE' => hash_hmac('sha512', $body, 'test-secret')], $body)->assertOk();
        $this->assertEquals(10500, $this->customer->fresh()->balance);
        $this->assertSame(1, DB::table('wallets')->count());
    }
}
