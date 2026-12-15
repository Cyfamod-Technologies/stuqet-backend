<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class FoodReferenceMigrationTest extends TestCase
{
    public function test_migration_backfills_existing_food_assignments_and_can_roll_back(): void
    {
        config(['database.default' => 'reference_test', 'database.connections.reference_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        Schema::create('categories', fn (Blueprint $t) => $t->id());
        Schema::create('products', function (Blueprint $t) { $t->id(); $t->string('listing_type'); $t->integer('category_id'); });
        Schema::create('product_categories', function (Blueprint $t) { $t->integer('product_id'); $t->integer('category_id'); });
        Schema::create('searches', function (Blueprint $t) { $t->id(); $t->string('query'); });
        DB::table('categories')->insert([['id' => 1], ['id' => 2], ['id' => 3]]);
        DB::table('products')->insert(['id' => 1, 'listing_type' => 'food', 'category_id' => 1]);
        DB::table('product_categories')->insert(['product_id' => 1, 'category_id' => 2]);
        $migration = require database_path('migrations/2026_12_15_000001_add_category_listing_type_and_search_scope.php');
        $migration->up();
        $this->assertSame([1, 2], DB::table('categories')->where('listing_type', 'food')->orderBy('id')->pluck('id')->all());
        $this->assertSame('product', DB::table('categories')->where('id', 3)->value('listing_type'));
        $this->assertTrue(Schema::hasColumns('searches', ['listing_type', 'school_id']));
        $migration->down();
        $this->assertFalse(Schema::hasColumn('categories', 'listing_type'));
        $this->assertFalse(Schema::hasColumn('searches', 'school_id'));
        $this->assertSame(3, DB::table('categories')->count());
    }
}
