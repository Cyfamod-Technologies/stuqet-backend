<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ProductService;
use App\Services\ProductStockService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AdminFoodProductTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'admin_food_test', 'database.connections.admin_food_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        Cache::flush();
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('user_type'); $t->boolean('banned')->default(0); $t->timestamps(); });
        Schema::create('shops', function (Blueprint $t) { $t->id(); $t->integer('user_id'); $t->string('business_category'); $t->string('student_status')->default('non_student'); $t->integer('school_id')->nullable(); $t->timestamps(); });
        Schema::create('addons', function (Blueprint $t) { $t->id(); $t->string('unique_identifier'); $t->integer('activated'); });
        Schema::create('products', function (Blueprint $t) {
            $t->id(); $t->integer('user_id'); $t->string('name'); $t->string('slug'); $t->string('added_by');
            $t->integer('category_id'); $t->string('listing_type'); $t->text('food_meta'); $t->text('service_meta')->nullable();
            $t->integer('school_id')->nullable(); $t->text('tags')->nullable();
            foreach (['unit_price', 'discount', 'weight', 'shipping_cost'] as $column) $t->decimal($column)->default(0);
            foreach (['draft', 'current_stock', 'low_stock_quantity', 'show_estimated_shipping_time', 'show_shipping_note', 'show_warranty_note', 'show_delivery_notes', 'has_warranty', 'approved', 'published', 'variant_product'] as $column) $t->integer($column)->default(0);
            foreach (['meta_title', 'meta_description', 'meta_img', 'shipping_type', 'discount_start_date', 'discount_end_date', 'colors', 'choice_options', 'attributes'] as $column) $t->text($column)->nullable();
            $t->timestamps();
        });
        Schema::create('product_stocks', function (Blueprint $t) { $t->id(); $t->integer('product_id'); $t->string('variant'); $t->integer('qty'); $t->decimal('price'); $t->string('sku')->nullable(); $t->timestamps(); });
        $admin = new User; $admin->name = 'Admin'; $admin->user_type = 'admin'; $admin->save(); $this->actingAs($admin);
        DB::table('users')->insert(['id' => 2, 'name' => 'Food vendor', 'user_type' => 'seller']);
        DB::table('shops')->insert(['user_id' => 2, 'business_category' => 'food']);
    }

    private function payload(): array
    {
        return ['name' => 'Admin Jollof', 'listing_type' => 'food', 'seller_user_id' => 2, 'category_id' => 1,
            'unit_price' => 2500, 'button' => 'publish', 'shipping_type' => 'flat_rate', 'flat_shipping_cost' => 0,
            'food_meta' => ['short_description' => 'Rice bowl', 'availability_mode' => 'always', 'stock_mode' => 'unlimited', 'delivery_options' => ['pickup'], 'prep_time_value' => 15, 'prep_time_unit' => 'minutes']];
    }

    public function test_admin_food_creation_assigns_the_existing_vendor_and_creates_purchasable_stock(): void
    {
        $product = app(ProductService::class)->store($this->payload());
        app(ProductStockService::class)->store(['product_id' => $product->id, 'unit_price' => 2500, 'food_meta' => $this->payload()['food_meta']], $product);
        $this->assertSame(2, (int) $product->user_id);
        $this->assertSame('seller', $product->added_by);
        $this->assertSame('food', $product->listing_type);
        $this->assertSame(999999, (int) $product->stocks()->sole()->qty);
        $this->assertSame('Rice bowl', $product->food_meta['short_description']);
    }

    public function test_product_shop_cannot_be_assigned_an_admin_created_food_dish(): void
    {
        DB::table('shops')->update(['business_category' => 'product']);
        try {
            app(ProductService::class)->store($this->payload());
            $this->fail('Expected invalid food seller.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('seller_user_id', $e->errors());
            $this->assertSame(0, DB::table('products')->count());
        }
    }
}
