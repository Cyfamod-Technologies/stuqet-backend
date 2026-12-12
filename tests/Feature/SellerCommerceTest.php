<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\V2\Seller\OrderController;
use App\Http\Controllers\Api\V2\Seller\ProductController;
use App\Http\Controllers\Api\V2\Seller\SupportTicketController;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SellerCommerceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'commerce_test', 'database.connections.commerce_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        Schema::create('users', function (Blueprint $table) { $table->id(); $table->string('name'); $table->string('user_type'); $table->boolean('banned')->default(false); $table->timestamps(); });
        Schema::create('tickets', function (Blueprint $table) { $table->id(); $table->bigInteger('code'); $table->integer('user_id'); $table->string('subject'); $table->text('details'); $table->text('files')->nullable(); $table->string('status'); $table->integer('viewed'); $table->integer('client_viewed'); $table->timestamps(); });
        Schema::create('ticket_replies', function (Blueprint $table) { $table->id(); $table->integer('ticket_id'); $table->integer('user_id'); $table->text('reply'); $table->text('files')->nullable(); $table->timestamps(); });
        Schema::create('orders', function (Blueprint $table) { $table->id(); $table->integer('seller_id'); $table->string('code'); $table->string('shipping_address')->nullable(); $table->string('payment_type')->default('paystack'); $table->string('payment_status')->default('unpaid'); $table->string('delivery_status')->default('pending'); $table->decimal('grand_total', 12, 2)->default(5000); $table->timestamps(); });
        Schema::create('order_details', function (Blueprint $table) { $table->id(); $table->integer('order_id'); $table->integer('product_id')->nullable(); });
        Schema::create('products', function (Blueprint $table) { $table->id(); $table->integer('user_id'); $table->string('listing_type')->nullable(); $table->integer('published')->default(0); $table->integer('seller_featured')->default(0); $table->timestamps(); });
        foreach (['translations', 'app_translations'] as $name) Schema::create($name, function (Blueprint $table) { $table->id(); $table->string('lang'); $table->string('lang_key'); $table->text('lang_value'); $table->timestamps(); });
        Cache::put('business_settings', collect([(object) ['type' => 'decimal_separator', 'value' => 1], (object) ['type' => 'no_of_decimals', 'value' => 2], (object) ['type' => 'symbol_format', 'value' => 1]]));
        session()->put('currency_symbol', '₦');
        $user = new User; $user->name = 'Vendor'; $user->user_type = 'seller'; $user->save();
        $this->actingAs($user);
    }

    private function request(array $input = []): Request
    {
        $request = Request::create('/', 'POST', $input); $request->setUserResolver(fn () => auth()->user()); return $request;
    }

    public function test_support_ticket_creation_detail_and_reply_use_the_existing_tables(): void
    {
        $controller = new SupportTicketController;
        $response = $controller->store($this->request(['subject' => 'Product problem', 'details' => 'Please help me with this product.']));
        $this->assertSame(201, $response->status());
        $id = $response->getData(true)['data']['id'];
        $controller->reply($this->request(['reply' => 'Here is another detail.']), $id);
        $detail = $controller->show($this->request(), $id)->getData(true);
        $this->assertCount(2, $detail['replies']);
        $this->assertTrue($detail['replies'][1]['mine']);
        $this->assertSame(1, DB::table('tickets')->count());
        $route = app('router')->getRoutes()->match(Request::create('/api/v2/seller/support/tickets', 'POST'));
        $this->assertStringContainsString('SupportTicketController@store', $route->getActionName());
    }

    public function test_another_sellers_support_ticket_is_not_accessible(): void
    {
        $ticket = (new SupportTicketController)->store($this->request(['subject' => 'Private ticket', 'details' => 'This is a private support request.']))->getData(true)['data'];
        DB::table('tickets')->update(['user_id' => 999]);
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        (new SupportTicketController)->show($this->request(), $ticket['id']);
    }

    public function test_order_filters_and_customer_fields_are_backed_by_saved_order_data(): void
    {
        DB::table('orders')->insert([
            ['seller_id' => auth()->id(), 'code' => 'MATCH-1', 'shipping_address' => json_encode(['name' => 'A customer']), 'created_at' => '2026-12-10 12:00:00'],
            ['seller_id' => 999, 'code' => 'MATCH-2', 'shipping_address' => '{}', 'created_at' => '2026-12-10 12:00:00'],
            ['seller_id' => auth()->id(), 'code' => 'OLD', 'shipping_address' => '{}', 'created_at' => '2026-11-01 12:00:00'],
        ]);
        $response = (new OrderController)->getOrderList($this->request(['search' => 'MATCH', 'from' => '2026-12-01', 'to' => '2026-12-31']))->toResponse($this->request())->getData(true);
        $this->assertSame(1, $response['meta']['total']);
        $this->assertSame('A customer', $response['data'][0]['customer']);
    }

    public function test_other_sellers_orders_are_rejected_before_status_side_effects(): void
    {
        $id = DB::table('orders')->insertGetId(['seller_id' => 999, 'code' => 'OTHER']);
        $this->mock(OrderService::class)->shouldNotReceive('handle_delivery_status');
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        (new OrderController)->update_delivery_status($this->request(['order_id' => $id, 'status' => 'delivered']));
    }

    public function test_repeating_a_delivery_status_does_not_repeat_notifications_or_refunds(): void
    {
        $id = DB::table('orders')->insertGetId(['seller_id' => auth()->id(), 'code' => 'CANCELLED', 'delivery_status' => 'cancelled']);
        $this->mock(OrderService::class)->shouldNotReceive('handle_delivery_status');
        $response = (new OrderController)->update_delivery_status($this->request(['order_id' => $id, 'status' => 'cancelled']));
        $this->assertTrue($response->getData(true)['result']);
    }

    public function test_delivered_order_can_still_receive_its_payment_confirmation(): void
    {
        $id = DB::table('orders')->insertGetId(['seller_id' => auth()->id(), 'code' => 'DELIVERED', 'delivery_status' => 'delivered']);
        $this->mock(OrderService::class)->shouldReceive('handle_payment_status')->once();
        $response = (new OrderController)->update_payment_status($this->request(['order_id' => $id, 'status' => 'paid']));
        $this->assertTrue($response->getData(true)['result']);
    }

    public function test_featured_toggle_uses_the_backend_featured_status_field(): void
    {
        $id = DB::table('products')->insertGetId(['user_id' => auth()->id()]);
        app(ProductController::class)->change_featured_status($this->request(['id' => $id, 'featured_status' => 1]));
        $this->assertEquals(1, DB::table('products')->where('id', $id)->value('seller_featured'));
    }
}
