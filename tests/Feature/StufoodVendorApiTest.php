<?php
namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StufoodVendorApiTest extends TestCase
{
    private User $seller;
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'vendor_api_test', 'database.connections.vendor_api_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''], 'paystack.secretKey' => 'fake-secret', 'app.system_key' => 'test-key']);
        Cache::flush(); Http::preventStrayRequests();
        Cache::put('business_settings', collect([(object) ['type' => 'decimal_separator', 'value' => 1], (object) ['type' => 'no_of_decimals', 'value' => 2], (object) ['type' => 'symbol_format', 'value' => 1]]));
        session()->put('currency_symbol', '₦');
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('user_type'); $t->boolean('banned')->default(false); $t->string('phone')->nullable(); $t->integer('avatar_original')->nullable(); $t->timestamps(); });
        Schema::create('shops', function (Blueprint $t) { $t->id(); $t->integer('user_id'); $t->string('name')->default('Kitchen'); $t->string('business_category')->default('food'); $t->text('business_info')->nullable(); $t->string('bank_name')->nullable(); $t->string('bank_acc_name')->nullable(); $t->string('bank_acc_no')->nullable(); $t->string('bank_routing_no')->nullable(); $t->integer('bank_payment_status')->default(0); $t->boolean('verification_status')->default(false); $t->text('verification_info')->nullable(); $t->decimal('admin_to_pay', 12, 2)->default(10000); $t->timestamps(); });
        Schema::create('conversations', function (Blueprint $t) { $t->id(); $t->integer('sender_id'); $t->integer('receiver_id'); $t->string('title'); $t->boolean('sender_viewed')->default(false); $t->boolean('receiver_viewed')->default(false); $t->timestamps(); });
        Schema::create('messages', function (Blueprint $t) { $t->id(); $t->integer('conversation_id'); $t->integer('user_id'); $t->text('message'); $t->timestamps(); });
        Schema::create('business_settings', function (Blueprint $t) { $t->id(); $t->string('type'); $t->text('value'); });
        Schema::create('coupons', function (Blueprint $t) { $t->id(); $t->integer('user_id'); $t->string('code'); });
        Schema::create('uploads', function (Blueprint $t) { $t->id(); $t->integer('user_id'); $t->string('type'); $t->string('file_name')->nullable(); $t->string('external_link')->nullable(); $t->softDeletes(); });
        foreach (['translations', 'app_translations'] as $table) Schema::create($table, function (Blueprint $t) { $t->id(); $t->string('lang'); $t->string('lang_key'); $t->text('lang_value'); $t->timestamps(); });
        $this->seller = new User; $this->seller->name = 'Kitchen'; $this->seller->user_type = 'seller'; $this->seller->save();
        DB::table('shops')->insert(['user_id' => $this->seller->id]);
        $this->withHeader('System-Key', 'test-key'); Sanctum::actingAs($this->seller);
    }

    public function test_shop_verification_changes_and_deletion_invalidate_the_public_seller_cache(): void
    {
        $shop = \App\Models\Shop::where('user_id', $this->seller->id)->firstOrFail();
        Cache::put('verified_sellers_id', [999]);
        $shop->verification_status = 1; $shop->save();
        $this->assertFalse(Cache::has('verified_sellers_id'));
        Cache::put('verified_sellers_id', [$this->seller->id]);
        $shop->delete();
        $this->assertFalse(Cache::has('verified_sellers_id'));
    }

    public function test_all_private_seller_routes_have_the_role_middleware_and_public_registration_stays_public(): void
    {
        foreach (app('router')->getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'api/v2/seller/') && in_array('auth:sanctum', $route->gatherMiddleware())) $this->assertContains(\App\Http\Middleware\ActiveSeller::class, $route->gatherMiddleware(), $route->uri());
        }
        $customer = new User; $customer->name = 'Customer'; $customer->user_type = 'customer'; $customer->save(); Sanctum::actingAs($customer);
        foreach (['dashboard/sales-stat', 'conversations', 'coupon/all', 'package/info', 'file/all', 'banks'] as $path) $this->getJson('/api/v2/seller/'.$path)->assertForbidden();
        Sanctum::actingAs($this->seller); $this->seller->banned = true; $this->seller->save();
        $this->getJson('/api/v2/seller/banks')->assertForbidden();
    }

    public function test_messages_are_owned_and_opening_marks_seen(): void
    {
        DB::table('business_settings')->insert(['type' => 'conversation_system', 'value' => '1']);
        $own = DB::table('conversations')->insertGetId(['sender_id' => 90, 'receiver_id' => $this->seller->id, 'title' => 'Own']);
        $foreign = DB::table('conversations')->insertGetId(['sender_id' => 90, 'receiver_id' => 999, 'title' => 'Foreign']);
        $this->postJson('/api/v2/seller/conversations/message/store', ['conversation_id' => $foreign, 'message' => 'Intrusion'])->assertNotFound();
        $this->postJson('/api/v2/seller/conversations/message/store', ['conversation_id' => 9999, 'message' => 'Missing'])->assertNotFound();
        $this->postJson('/api/v2/seller/conversations/message/store', ['conversation_id' => $own, 'message' => 'Hello'])->assertOk();
        $this->assertEquals(1, DB::table('messages')->count());
        $this->getJson('/api/v2/seller/conversations/show/'.$own)->assertOk();
        $this->assertEquals(1, DB::table('conversations')->where('id', $own)->value('receiver_viewed'));
        $this->getJson('/api/v2/seller/conversations?per_page=1')->assertOk()->assertJsonPath('meta.total', 1);
    }

    public function test_coupon_ownership_is_enforced_before_edit_or_delete(): void
    {
        $id = DB::table('coupons')->insertGetId(['user_id' => 999, 'code' => 'FOREIGN']);
        $this->getJson('/api/v2/seller/coupon/edit/'.$id)->assertNotFound();
        $this->getJson('/api/v2/seller/coupon/delete/'.$id)->assertNotFound();
        $coupon = \App\Models\Coupon::findOrFail($id);
        $request = \App\Http\Requests\CouponRequest::create('/', 'POST');
        try { (new \App\Http\Controllers\Api\V2\Seller\CouponController)->update($request, $coupon); $this->fail('Foreign coupon updated'); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { $this->assertSame(404, $e->getStatusCode()); }
    }

    public function test_bank_resolution_is_server_verified_and_withdrawals_require_the_saved_identity(): void
    {
        Http::fake(['api.paystack.co/bank/resolve*' => Http::response(['status' => true, 'data' => ['account_name' => 'VERIFIED OWNER']]), 'api.paystack.co/bank*' => Http::response(['status' => true, 'data' => [['name' => 'Test Bank', 'code' => '058', 'active' => true]]])]);
        $this->getJson('/api/v2/seller/banks')->assertOk()->assertJsonPath('data.0.code', '058');
        $this->getJson('/api/v2/seller/banks')->assertOk(); Http::assertSentCount(1);
        $this->postJson('/api/v2/seller/bank/resolve', ['bank_code' => '058', 'account_number' => '0123456789'])->assertOk()->assertJsonPath('data.account_name', 'VERIFIED OWNER');
        $this->postJson('/api/v2/seller/withdraw-request/store', ['amount' => 5000])->assertUnprocessable()->assertJsonValidationErrors('bank_acc_no');
        $this->postJson('/api/v2/seller/shop-update', ['bank_name' => 'Test Bank', 'bank_acc_name' => 'FORGED NAME', 'bank_acc_no' => '0123456789', 'bank_routing_no' => '058'])->assertOk();
        $shop = \App\Models\Shop::first(); $this->assertTrue(\App\Support\VerifiedSellerBank::check($shop)); $this->assertSame('VERIFIED OWNER', $shop->bank_acc_name);
        $shop->bank_acc_no = '9999999999'; $this->assertFalse(\App\Support\VerifiedSellerBank::check($shop));
    }

    public function test_verification_configuration_missing_files_and_approved_resubmission_are_safe(): void
    {
        $this->getJson('/api/v2/seller/shop-verify-form')->assertOk()->assertExactJson([]);
        $this->postJson('/api/v2/seller/shop-verify-info-store', [])->assertUnprocessable();
        DB::table('business_settings')->insert(['type' => 'verification_form', 'value' => json_encode([['type' => 'file', 'label' => 'Document']])]);
        $this->postJson('/api/v2/seller/shop-verify-info-store', [])->assertUnprocessable()->assertJsonValidationErrors('element_0');
        DB::table('shops')->update(['verification_status' => true]);
        $this->postJson('/api/v2/seller/shop-verify-info-store', [])->assertUnprocessable();
    }

    public function test_upload_rejects_path_and_executable_bytes_and_version_is_configured_per_app(): void
    {
        $this->postJson('/api/v2/file/image-upload', ['filename' => '../../bad.php', 'image' => base64_encode('<?php echo 1;')])->assertUnprocessable();
        config(['mobile.vendor.ios' => '2.0.1']);
        $this->getJson('/api/v2/get-app-version?app=vendor&platform=ios')->assertOk()->assertJsonPath('version', '2.0.1');
        $this->getJson('/api/v2/get-app-version?app=unknown')->assertUnprocessable();
    }

    private function catalog(): int
    {
        Schema::create('products', function (Blueprint $t) { $t->id(); $t->integer('user_id'); $t->string('name'); $t->string('slug')->default('dish'); $t->string('listing_type')->default('food'); $t->json('food_meta')->nullable(); $t->integer('digital')->default(0); $t->integer('auction_product')->default(0); $t->integer('wholesale_product')->default(0); $t->integer('approved')->default(1); $t->integer('featured')->default(1); $t->integer('todays_deal')->default(1); $t->integer('published')->default(1); $t->integer('seller_featured')->default(0); $t->integer('category_id')->nullable(); $t->integer('school_id')->nullable(); $t->integer('thumbnail_img')->nullable(); $t->integer('num_of_sale')->default(0); $t->string('unit')->default('bowl'); $t->string('tags')->default('original'); $t->decimal('unit_price', 12, 2)->default(2000); $t->timestamps(); });
        Schema::create('product_translations', function (Blueprint $t) { $t->id(); $t->integer('product_id'); $t->string('lang'); $t->string('name')->nullable(); $t->string('unit')->nullable(); $t->text('description')->nullable(); $t->timestamps(); });
        Schema::create('product_taxes', function (Blueprint $t) { $t->id(); $t->integer('product_id'); });
        Schema::create('schools', fn (Blueprint $t) => $t->id());
        Schema::create('product_stocks', function (Blueprint $t) { $t->id(); $t->integer('product_id'); $t->string('variant')->default(''); $t->integer('qty')->default(8); $t->decimal('price', 12, 2)->default(2000); $t->timestamps(); });
        Schema::create('categories', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('listing_type')->default('product'); $t->integer('parent_id')->default(0); $t->integer('digital')->default(0); });
        Schema::create('category_translations', function (Blueprint $t) { $t->id(); $t->integer('category_id'); $t->string('lang'); $t->string('name'); });
        Schema::create('product_categories', function (Blueprint $t) { $t->id(); $t->integer('product_id'); $t->integer('category_id'); });
        $id = DB::table('products')->insertGetId(['user_id' => $this->seller->id, 'name' => 'Rice', 'food_meta' => json_encode(['stock_mode' => 'limited', 'availability_mode' => 'always', 'manual_override' => 'auto', 'delivery_options' => ['pickup']])]);
        DB::table('product_stocks')->insert(['product_id' => $id]);
        return $id;
    }

    public function test_partial_food_edit_preserves_approval_admin_flags_options_and_stock(): void
    {
        $id = $this->catalog();
        $stock = DB::table('product_stocks')->value('id');
        $this->postJson('/api/v2/seller/products/update/'.$id, ['name' => 'New rice', 'featured' => 0, 'todays_deal' => 0, 'approved' => 0])->assertOk();
        $row = DB::table('products')->first();
        $this->assertSame('New rice', $row->name); $this->assertEquals(1, $row->approved); $this->assertEquals(1, $row->featured); $this->assertEquals(1, $row->todays_deal);
        $this->assertSame('original', $row->tags); $this->assertSame('bowl', $row->unit);
        $this->assertEquals($stock, DB::table('product_stocks')->value('id')); $this->assertEquals(8, DB::table('product_stocks')->value('qty'));
        $this->postJson('/api/v2/seller/products/update/'.$id, ['listing_type' => 'product', 'name' => 'Not food'])->assertUnprocessable();
        $this->assertSame('food', DB::table('products')->value('listing_type'));
        $this->getJson('/api/v2/seller/products/all?listing_type=food&published=1&availability=always&per_page=1')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('filter_counts.always', 1);
    }

    public function test_food_order_sequence_and_required_cancellation_reason(): void
    {
        $id = $this->catalog();
        Schema::create('orders', function (Blueprint $t) { $t->id(); $t->integer('seller_id'); $t->string('delivery_status')->default('pending'); $t->string('payment_status')->default('unpaid'); $t->text('cancel_reason')->nullable(); $t->timestamps(); });
        Schema::create('order_details', function (Blueprint $t) { $t->id(); $t->integer('order_id'); $t->integer('product_id'); $t->integer('quantity')->default(2); });
        $order = DB::table('orders')->insertGetId(['seller_id' => $this->seller->id]); DB::table('order_details')->insert(['order_id' => $order, 'product_id' => $id]);
        $this->mock(\App\Services\OrderService::class, function ($mock) { $mock->shouldReceive('handle_delivery_status')->once()->andReturnUsing(function ($request) { DB::table('orders')->where('id', $request->order_id)->update(['delivery_status' => $request->status]); }); });
        $path = '/api/v2/seller/orders/update-delivery-status';
        $this->postJson($path, ['order_id' => $order, 'status' => 'cancelled', 'cancel_reason' => 'unknown'])->assertUnprocessable();
        $this->postJson($path, ['order_id' => $order, 'status' => 'cancelled', 'cancel_reason' => 'other', 'cancel_note' => str_repeat('x', 241)])->assertUnprocessable();
        $this->postJson($path, ['order_id' => $order, 'status' => 'delivered'])->assertUnprocessable();
        $this->postJson($path, ['order_id' => $order, 'status' => 'cancelled'])->assertUnprocessable()->assertJsonValidationErrors('cancel_reason');
        DB::table('orders')->where('id', $order)->update(['delivery_status' => 'on_the_way']);
        $this->postJson($path, ['order_id' => $order, 'status' => 'cancelled', 'cancel_reason' => 'item_unavailable', 'cancel_note' => 'Last portion unavailable'])->assertOk();
        $this->assertSame('item_unavailable: Last portion unavailable', DB::table('orders')->value('cancel_reason'));
        $this->assertEquals(10, DB::table('product_stocks')->value('qty'));
        $this->postJson($path, ['order_id' => $order, 'status' => 'cancelled', 'cancel_reason' => 'item_unavailable'])->assertOk();
        $this->assertEquals(10, DB::table('product_stocks')->value('qty'));
    }

    public function test_support_attachments_reuse_owned_uploads_and_existing_file_columns(): void
    {
        Schema::create('tickets', function (Blueprint $t) { $t->id(); $t->bigInteger('code'); $t->integer('user_id'); $t->string('subject'); $t->text('details'); $t->text('files')->nullable(); $t->string('status'); $t->integer('viewed'); $t->integer('client_viewed'); $t->timestamps(); });
        Schema::create('ticket_replies', function (Blueprint $t) { $t->id(); $t->integer('ticket_id'); $t->integer('user_id'); $t->text('reply'); $t->text('files')->nullable(); $t->timestamps(); });
        DB::table('uploads')->insert([['id' => 1, 'user_id' => $this->seller->id, 'type' => 'image', 'file_name' => 'uploads/test.jpg'], ['id' => 2, 'user_id' => 999, 'type' => 'image', 'file_name' => 'uploads/foreign.jpg']]);
        $payload = ['subject' => 'Please help', 'details' => 'Details for support to read.'];
        $this->postJson('/api/v2/seller/support/tickets', $payload + ['attachments' => '2'])->assertUnprocessable();
        $ticket = $this->postJson('/api/v2/seller/support/tickets', $payload + ['attachments' => '1'])->assertCreated()->json('data.id');
        $this->postJson('/api/v2/seller/support/tickets/'.$ticket.'/reply', ['attachments' => '1'])->assertOk();
        $this->getJson('/api/v2/seller/support/tickets/'.$ticket)->assertOk()->assertJsonCount(1, 'replies.0.attachments')->assertJsonCount(1, 'replies.1.attachments');
        $this->getJson('/api/v2/seller/support/tickets?per_page=1')->assertOk()->assertJsonPath('meta.total', 1);
    }

    public function test_phone_migration_normalizes_and_refuses_ambiguous_owners(): void
    {
        DB::table('users')->where('id', $this->seller->id)->update(['phone' => ' +234 801-234-5678']);
        $migration = require database_path('migrations/2026_12_12_000002_normalize_seller_phone_numbers.php');
        $migration->up();
        $this->assertSame('2348012345678', DB::table('users')->value('phone'));
        DB::table('users')->insert(['name' => 'Duplicate', 'user_type' => 'seller', 'phone' => '+234 8012345678']);
        $this->expectException(\RuntimeException::class);
        $migration->up();
    }

    public function test_food_handling_tags_are_validated_and_preserved_by_normalization(): void
    {
        $meta = ['short_description' => 'Rice', 'stock_mode' => 'unlimited', 'availability_mode' => 'always', 'delivery_options' => ['pickup'], 'prep_time_value' => 15, 'prep_time_unit' => 'minutes', 'handling_tags' => ['hot', 'upright']];
        $rules = \App\Support\FoodListingRules::rules();
        $this->assertFalse(\Illuminate\Support\Facades\Validator::make(['food_meta' => $meta], $rules)->fails());
        $this->assertSame(['hot', 'upright'], app(\App\Services\ProductService::class)->normalizeFoodMeta($meta, 'food')['handling_tags']);
        $meta['handling_tags'] = ['unsafe'];
        $this->assertTrue(\Illuminate\Support\Facades\Validator::make(['food_meta' => $meta], $rules)->fails());
    }

    public function test_food_categories_keep_ancestors_and_exclude_unrelated_branches(): void
    {
        $id = $this->catalog();
        DB::table('categories')->insert([['id' => 1, 'name' => 'Meals', 'parent_id' => 0, 'listing_type' => 'food'], ['id' => 2, 'name' => 'Rice', 'parent_id' => 1, 'listing_type' => 'food'], ['id' => 3, 'name' => 'Phones', 'parent_id' => 0, 'listing_type' => 'product']]);
        DB::table('product_categories')->insert(['product_id' => $id, 'category_id' => 2]);
        $this->getJson('/api/v2/seller/products/categories?listing_type=food')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Meals')->assertJsonPath('data.0.child.0.name', 'Rice');
    }

    public function test_food_category_picker_includes_an_empty_explicitly_classified_category(): void
    {
        $this->catalog();
        DB::table('categories')->insert(['name' => 'Swallow', 'parent_id' => 0, 'listing_type' => 'food']);
        $this->getJson('/api/v2/seller/products/categories?listing_type=food')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Swallow');
    }

    public function test_sales_stats_use_delivery_date_and_recorded_seller_earnings(): void
    {
        Schema::create('orders', function (Blueprint $t) { $t->id(); $t->integer('seller_id'); $t->string('delivery_status'); $t->timestamp('delivered_date')->nullable(); $t->decimal('grand_total', 12, 2); $t->timestamps(); });
        Schema::create('commission_histories', function (Blueprint $t) { $t->id(); $t->integer('order_id'); $t->integer('seller_id'); $t->decimal('seller_earning', 12, 2); });
        $order = DB::table('orders')->insertGetId(['seller_id' => $this->seller->id, 'delivery_status' => 'delivered', 'delivered_date' => now(), 'grand_total' => 5000, 'created_at' => now()->subMonth()]);
        DB::table('commission_histories')->insert(['seller_id' => $this->seller->id, 'order_id' => $order, 'seller_earning' => 4500]);
        $this->getJson('/api/v2/seller/dashboard/sales-stat')->assertOk()->assertJsonPath('1.total', 4500)->assertJsonPath('1.gross_sales', 5000)->assertJsonPath('1.seller_earnings', 4500);
    }
}
