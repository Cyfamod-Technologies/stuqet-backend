<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (DB::table('shops')->select('user_id', 'business_category')->groupBy('user_id', 'business_category')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('Resolve duplicate shops for the same owner/category before platform activation. No shops were merged.');
        }
        Schema::table('shops', fn (Blueprint $t) => $t->unique(['user_id', 'business_category'], 'shops_owner_category_unique'));
        Schema::table('seller_platform_verifications', function (Blueprint $t) { $t->unsignedBigInteger('shop_id')->nullable()->index(); $t->timestamp('activated_at')->nullable(); });
        // Bind existing seller sessions without changing their token values or expiration.
        DB::table('personal_access_tokens')->where('tokenable_type', \App\Models\User::class)->orderBy('id')->chunkById(200, function ($tokens) {
            foreach ($tokens as $token) {
                if (json_decode($token->abilities ?? '[]', true) !== ['*'] || !DB::table('users')->where('id', $token->tokenable_id)->where('user_type', 'seller')->exists()) continue;
                $shop = DB::table('shops')->where('user_id', $token->tokenable_id)->orderBy('id')->first();
                $platform = $shop ? array_search($shop->business_category, \App\Services\SellerPlatformVerification::CATEGORIES, true) : false;
                if ($platform) DB::table('personal_access_tokens')->where('id', $token->id)->update(['abilities' => json_encode(['seller:platform:'.$platform, 'seller:shop:'.$shop->id])]);
            }
        });
        foreach (['orders' => 'seller_id', 'payments' => 'seller_id', 'seller_withdraw_requests' => 'user_id'] as $table => $owner) {
            Schema::table($table, fn (Blueprint $t) => $t->unsignedBigInteger('shop_id')->nullable()->index());
            // Before cross-platform activation every existing record belongs to the original shop.
            DB::table($table)->whereNull('shop_id')->update(['shop_id' => DB::raw('(SELECT MIN(shops.id) FROM shops WHERE shops.user_id = '.$table.'.'.$owner.')')]);
        }
    }
    public function down(): void
    {
        if (DB::table('seller_platform_verifications')->whereNotNull('activated_at')->exists()) throw new RuntimeException('Platform shops are active. Preserve their shop links; do not roll back this migration.');
        foreach (['orders', 'payments', 'seller_withdraw_requests'] as $table) Schema::table($table, fn (Blueprint $t) => $t->dropColumn('shop_id'));
        Schema::table('seller_platform_verifications', function (Blueprint $t) { $t->dropColumn(['shop_id', 'activated_at']); });
        Schema::table('shops', fn (Blueprint $t) => $t->dropUnique('shops_owner_category_unique'));
    }
};
