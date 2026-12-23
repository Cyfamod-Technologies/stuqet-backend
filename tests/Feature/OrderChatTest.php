<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OrderChatTest extends TestCase
{
    private User $customer;
    private User $seller;
    private int $orderId;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'order_chat_test', 'database.connections.order_chat_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''], 'app.system_key' => 'test-key']);
        Cache::flush();
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('email')->nullable(); $t->string('user_type'); $t->boolean('banned')->default(false); $t->integer('avatar_original')->nullable(); $t->timestamps(); });
        Schema::create('shops', function (Blueprint $t) { $t->id(); $t->integer('user_id'); $t->string('name'); $t->string('business_category')->default('food'); $t->integer('logo')->nullable(); $t->timestamps(); });
        Schema::create('orders', function (Blueprint $t) { $t->id(); $t->string('code'); $t->integer('user_id'); $t->integer('seller_id'); $t->integer('shop_id')->nullable(); $t->integer('assign_delivery_boy')->nullable(); $t->string('delivery_status')->default('pending'); $t->string('payment_status')->default('unpaid'); $t->string('payment_type')->default('cash_on_delivery'); $t->timestamps(); });
        Schema::create('conversations', function (Blueprint $t) { $t->id(); $t->integer('sender_id'); $t->integer('receiver_id'); $t->string('title')->nullable(); $t->boolean('sender_viewed')->default(true); $t->boolean('receiver_viewed')->default(false); $t->integer('order_id')->nullable(); $t->timestamps(); });
        Schema::create('messages', function (Blueprint $t) { $t->id(); $t->integer('conversation_id'); $t->integer('user_id'); $t->text('message'); $t->timestamps(); });
        Schema::create('uploads', function (Blueprint $t) { $t->id(); $t->integer('user_id')->nullable(); $t->string('type')->nullable(); $t->string('file_name')->nullable(); $t->string('external_link')->nullable(); $t->softDeletes(); });
        Schema::create('business_settings', function (Blueprint $t) { $t->id(); $t->string('type'); $t->text('value'); });
        foreach (['translations', 'app_translations'] as $table) Schema::create($table, function (Blueprint $t) { $t->id(); $t->string('lang'); $t->string('lang_key'); $t->text('lang_value'); $t->timestamps(); });

        $this->customer = $this->user('Ada Customer', 'customer');
        $this->seller = $this->user('Hen Owner', 'seller');
        $shopId = DB::table('shops')->insertGetId(['user_id' => $this->seller->id, 'name' => 'Hen Kitchen']);
        $this->orderId = DB::table('orders')->insertGetId(['code' => '20261223-0001', 'user_id' => $this->customer->id, 'seller_id' => $this->seller->id, 'shop_id' => $shopId]);
        $this->withHeader('System-Key', 'test-key');
    }

    private function user(string $name, string $type): User
    {
        $user = new User; $user->name = $name; $user->user_type = $type; $user->save();
        return $user;
    }

    public function test_customer_and_vendor_chat_about_an_order(): void
    {
        Sanctum::actingAs($this->customer);
        $this->getJson("/api/v2/orders/{$this->orderId}/messages")->assertOk()
            ->assertJsonPath('orderCode', '20261223-0001')->assertJsonPath('vendor.name', 'Hen Kitchen')->assertJsonCount(0, 'messages');
        $this->postJson("/api/v2/orders/{$this->orderId}/messages", ['text' => 'Is it ready?'])->assertCreated();

        $conversation = DB::table('conversations')->first();
        $this->assertSame($this->orderId, (int) $conversation->order_id);
        $this->assertSame('Order 20261223-0001', $conversation->title);
        $this->assertSame(0, (int) $conversation->receiver_viewed, 'The vendor has an unread message.');

        Sanctum::actingAs($this->seller);
        $this->getJson("/api/v2/seller/orders/{$this->orderId}/messages")->assertOk()
            ->assertJsonPath('customer.name', 'Ada Customer')
            ->assertJsonPath('messages.0.text', 'Is it ready?')->assertJsonPath('messages.0.sender', 'customer')->assertJsonPath('messages.0.mine', false);
        $this->assertSame(1, (int) DB::table('conversations')->value('receiver_viewed'));
        $this->postJson("/api/v2/seller/orders/{$this->orderId}/messages", ['text' => '<b>Ready</b> in 5 min'])->assertCreated();
        $this->assertSame(0, (int) DB::table('conversations')->value('sender_viewed'), 'The customer has an unread reply.');

        Sanctum::actingAs($this->customer);
        $this->getJson("/api/v2/orders/{$this->orderId}/messages")->assertOk()
            ->assertJsonCount(2, 'messages')
            ->assertJsonPath('messages.0.mine', true)
            ->assertJsonPath('messages.1.sender', 'vendor')->assertJsonPath('messages.1.text', 'Ready in 5 min');
        $this->assertSame(1, DB::table('conversations')->count(), 'Both sides write to one conversation.');
    }

    public function test_only_the_order_customer_and_vendor_can_read_or_write(): void
    {
        Sanctum::actingAs($this->user('Stranger', 'customer'));
        $this->getJson("/api/v2/orders/{$this->orderId}/messages")->assertNotFound();
        $this->postJson("/api/v2/orders/{$this->orderId}/messages", ['text' => 'Hi'])->assertNotFound();
        $this->getJson("/api/v2/seller/orders/{$this->orderId}/messages")->assertForbidden();

        Sanctum::actingAs($this->user('Other Kitchen', 'seller'));
        $this->getJson("/api/v2/seller/orders/{$this->orderId}/messages")->assertNotFound();
        $this->postJson("/api/v2/seller/orders/{$this->orderId}/messages", ['text' => 'Hi'])->assertNotFound();

        Sanctum::actingAs($this->customer);
        $this->postJson("/api/v2/orders/{$this->orderId}/messages", ['text' => ''])->assertUnprocessable();
        $this->assertSame(0, DB::table('messages')->count());
    }

    public function test_an_older_chat_matched_by_title_is_reused_and_linked(): void
    {
        $legacy = DB::table('conversations')->insertGetId(['sender_id' => $this->customer->id, 'receiver_id' => $this->seller->id, 'title' => 'Order 20261223-0001']);
        DB::table('messages')->insert(['conversation_id' => $legacy, 'user_id' => $this->customer->id, 'message' => 'Earlier']);
        Sanctum::actingAs($this->seller);
        $this->getJson("/api/v2/seller/orders/{$this->orderId}/messages")->assertOk()->assertJsonPath('messages.0.text', 'Earlier');
        $this->assertSame($this->orderId, (int) DB::table('conversations')->where('id', $legacy)->value('order_id'));
    }

    public function test_the_vendor_inbox_lists_the_order_chat(): void
    {
        DB::table('business_settings')->insert(['type' => 'conversation_system', 'value' => '1']);
        Sanctum::actingAs($this->customer);
        $this->postJson("/api/v2/orders/{$this->orderId}/messages", ['text' => 'Hello'])->assertCreated();
        Sanctum::actingAs($this->seller);
        $this->getJson('/api/v2/seller/conversations')->assertOk()->assertJsonPath('meta.total', 1);
    }

    public function test_vendor_inbox_and_thread_send_utc_iso_times(): void
    {
        // Database times are stored in the app timezone without an offset (TSK 00287).
        config(['app.timezone' => 'Africa/Lagos']); date_default_timezone_set('Africa/Lagos');
        try {
            DB::table('business_settings')->insert(['type' => 'conversation_system', 'value' => '1']);
            $chat = DB::table('conversations')->insertGetId(['sender_id' => $this->customer->id, 'receiver_id' => $this->seller->id, 'title' => 'Order 20261223-0001', 'order_id' => $this->orderId]);
            DB::table('messages')->insert(['conversation_id' => $chat, 'user_id' => $this->customer->id, 'message' => 'Hi', 'created_at' => '2026-12-23 01:54:12', 'updated_at' => '2026-12-23 01:54:12']);
            Sanctum::actingAs($this->seller);
            $this->getJson('/api/v2/seller/conversations')->assertOk()->assertJsonPath('data.0.last_message_at', '2026-12-23T00:54:12.000000Z');
            $this->getJson('/api/v2/seller/conversations/show/'.$chat)->assertOk()->assertJsonPath('data.0.created_at', '2026-12-23T00:54:12.000000Z');
        } finally {
            date_default_timezone_set('UTC');
        }
    }

    public function test_migration_adds_the_columns_and_links_existing_order_chats(): void
    {
        Schema::drop('orders'); Schema::drop('conversations');
        Schema::create('orders', function (Blueprint $t) { $t->id(); $t->string('code'); $t->integer('user_id'); $t->integer('seller_id'); });
        Schema::create('conversations', function (Blueprint $t) { $t->id(); $t->integer('sender_id'); $t->integer('receiver_id'); $t->string('title')->nullable(); });
        $order = DB::table('orders')->insertGetId(['code' => 'A1', 'user_id' => 1, 'seller_id' => 2]);
        $chat = DB::table('conversations')->insertGetId(['sender_id' => 1, 'receiver_id' => 2, 'title' => 'Order A1']);
        $product = DB::table('conversations')->insertGetId(['sender_id' => 1, 'receiver_id' => 2, 'title' => 'Blue shoes']);
        $foreign = DB::table('conversations')->insertGetId(['sender_id' => 9, 'receiver_id' => 2, 'title' => 'Order A1']);

        $migration = require database_path('migrations/2026_12_23_000001_add_order_chat_links.php');
        $migration->up();
        $migration->up(); // safe to run again
        $this->assertTrue(Schema::hasColumn('orders', 'assign_delivery_boy'));
        $this->assertSame($order, (int) DB::table('conversations')->where('id', $chat)->value('order_id'));
        $this->assertNull(DB::table('conversations')->where('id', $product)->value('order_id'));
        $this->assertNull(DB::table('conversations')->where('id', $foreign)->value('order_id'), 'Only the order customer and seller chat is linked.');

        $migration->down();
        $this->assertFalse(Schema::hasColumn('conversations', 'order_id'));
        $this->assertFalse(Schema::hasColumn('orders', 'assign_delivery_boy'));
    }

    public function test_admin_monitor_routes_are_admin_only_and_permission_checked(): void
    {
        $routes = app('router')->getRoutes();
        foreach (['order_conversations.index' => 'admin/order-conversations', 'order_conversations.show' => 'admin/order-conversations/{id}'] as $name => $uri) {
            $route = $routes->getByName($name);
            $this->assertNotNull($route, $name);
            $this->assertSame($uri, $route->uri());
            $this->assertContains('admin', $route->gatherMiddleware());
            $this->assertContains('permission:view_all_product_conversations', $route->controllerMiddleware());
        }
    }
}
