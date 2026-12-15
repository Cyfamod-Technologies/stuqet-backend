<?php

namespace Tests\Feature;

use App\Http\Controllers\SellerController;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AdminSellerRegistrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'admin_seller_test', 'database.connections.admin_seller_test' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true,
        ]]);
        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('email'); $t->string('phone')->nullable();
            $t->string('school_email')->nullable(); $t->timestamp('email_verified_at')->nullable();
            $t->string('user_type');
        });
        Schema::create('shops', function (Blueprint $t) {
            $t->id(); $t->string('name')->default('Shop'); $t->integer('user_id'); $t->string('business_category');
            $t->integer('registration_approval'); $t->integer('verification_status')->default(0); $t->timestamps();
        });
    }

    private function seller(string $category, int $approval, string $role = 'seller'): int
    {
        $id = DB::table('users')->insertGetId(['name' => 'Vendor', 'email' => uniqid().'@example.test',
            'school_email' => uniqid().'@students.example.test', 'user_type' => $role]);
        return DB::table('shops')->insertGetId(['user_id' => $id, 'business_category' => $category,
            'registration_approval' => $approval, 'created_at' => now()]);
    }

    public function test_all_sellers_includes_pending_food_and_approved_product_sellers_but_not_customers(): void
    {
        $food = $this->seller('food', 0);
        $product = $this->seller('product', 1);
        $this->seller('food', 1, 'customer');
        $view = app(SellerController::class)->index(Request::create('/admin/sellers'));
        $this->assertEqualsCanonicalizing([$food, $product], $view->getData()['shops']->pluck('id')->all());
        $this->assertSame(0, (int) DB::table('shops')->where('id', $food)->value('registration_approval'));
    }

    public function test_school_email_search_finds_a_pending_food_seller(): void
    {
        $id = $this->seller('food', 0);
        $this->seller('product', 1);
        $shop = Shop::findOrFail($id);
        $view = app(SellerController::class)->index(Request::create('/admin/sellers', 'GET', ['search' => $shop->user->school_email]));
        $this->assertSame([$id], $view->getData()['shops']->pluck('id')->all());
    }
    public function test_shop_name_search_respects_email_verification_filter(): void
    {
        $food = $this->seller('food', 0);
        DB::table('shops')->where('id', $food)->update(['name' => 'Hen Kitchen']);
        $this->seller('product', 1);
        $view = app(SellerController::class)->index(Request::create('/admin/sellers', 'GET', ['search' => 'Hen Kitchen']));
        $this->assertSame([$food], $view->getData()['shops']->pluck('id')->all());
        $view = app(SellerController::class)->index(Request::create('/admin/sellers', 'GET', ['search' => 'Hen Kitchen', 'verification_status' => 'verified']));
        $this->assertCount(0, $view->getData()['shops']);
    }

}
