<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('categories', fn (Blueprint $table) => $table->string('listing_type', 20)->default('product')->index());
        // Preserve existing food assignments; empty categories are classified explicitly by admins.
        $ids = DB::table('products')->where('listing_type', 'food')->pluck('category_id')->merge(
            DB::table('product_categories')->join('products', 'products.id', '=', 'product_categories.product_id')
                ->where('products.listing_type', 'food')->pluck('product_categories.category_id')
        )->unique();
        DB::table('categories')->whereIn('id', $ids)->update(['listing_type' => 'food']);
        Schema::table('searches', function (Blueprint $table) {
            $table->string('listing_type', 20)->nullable()->index();
            $table->unsignedBigInteger('school_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('searches', function (Blueprint $table) {
            $table->dropIndex(['listing_type']); $table->dropIndex(['school_id']);
            $table->dropColumn(['listing_type', 'school_id']);
        });
        Schema::table('categories', function (Blueprint $table) {
            $table->dropIndex(['listing_type']); $table->dropColumn('listing_type');
        });
    }
};
