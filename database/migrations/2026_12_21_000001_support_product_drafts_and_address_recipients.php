<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->integer('category_id')->nullable()->change());
        Schema::table('addresses', fn (Blueprint $table) => $table->string('recipient_name')->nullable());
    }

    public function down(): void
    {
        // Uncategorized drafts must be assigned a category before restoring a NOT NULL constraint.
        if (\Illuminate\Support\Facades\DB::table('products')->whereNull('category_id')->exists()) throw new \RuntimeException('Assign categories to uncategorized drafts before rollback.');
        Schema::table('products', fn (Blueprint $table) => $table->integer('category_id')->nullable(false)->change());
        Schema::table('addresses', fn (Blueprint $table) => $table->dropColumn('recipient_name'));
    }
};
