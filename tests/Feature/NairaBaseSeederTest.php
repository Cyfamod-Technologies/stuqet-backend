<?php

namespace Tests\Feature;

use Database\Seeders\NairaBaseSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class NairaBaseSeederTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'naira_test', 'database.connections.naira_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        Schema::create('currencies', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('code'); $t->string('symbol'); $t->decimal('exchange_rate', 12, 5); $t->integer('status'); $t->timestamps();
        });
        Schema::create('business_settings', function (Blueprint $t) { $t->id(); $t->string('type'); $t->string('value'); $t->timestamps(); });
        Schema::create('products', fn (Blueprint $t) => $t->id());
        DB::table('currencies')->insert(['name' => 'US Dollar', 'code' => 'USD', 'symbol' => '$', 'exchange_rate' => 1, 'status' => 1]);
        DB::table('business_settings')->insert(['type' => 'system_default_currency', 'value' => '1']);
    }

    public function test_fresh_install_uses_ngn_as_base_without_duplicate_rows(): void
    {
        $this->seed(NairaBaseSeeder::class);
        $this->seed(NairaBaseSeeder::class);
        $naira = DB::table('currencies')->where('code', 'NGN')->sole();
        $this->assertEquals(1, $naira->exchange_rate);
        $this->assertSame((string) $naira->id, DB::table('business_settings')->value('value'));
        $this->assertSame(1, DB::table('currencies')->where('status', 1)->count());
        $this->assertEquals(1500, convert_price(1500));
    }

    public function test_existing_catalog_amounts_prevent_automatic_currency_changes(): void
    {
        DB::table('products')->insert(['id' => 1]);
        $this->seed(NairaBaseSeeder::class);
        $this->assertSame('1', DB::table('business_settings')->value('value'));
        $this->assertSame(0, DB::table('currencies')->where('code', 'NGN')->count());
    }
}
