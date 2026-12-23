<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Order chat (customer <-> vendor) needs:
 * - orders.assign_delivery_boy: the rider of an order. OrderInteractionController and
 *   DeliveryBoyController already query it, but no migration created it, so every order
 *   chat call failed with "Unknown column" (bug sheet TSK 00285).
 * - conversations.order_id: links a chat to its order (it was only matched by the title
 *   "Order <code>"), so the vendor, the customer and the admin monitor find the same chat.
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('orders', 'assign_delivery_boy')) {
            Schema::table('orders', fn (Blueprint $t) => $t->unsignedBigInteger('assign_delivery_boy')->nullable()->index());
        }
        if (!Schema::hasColumn('conversations', 'order_id')) {
            Schema::table('conversations', fn (Blueprint $t) => $t->unsignedBigInteger('order_id')->nullable()->index());
        }
        // Link order chats created before this column existed.
        DB::table('conversations')->whereNull('order_id')->where('title', 'like', 'Order %')->orderBy('id')
            ->chunkById(200, function ($conversations) {
                foreach ($conversations as $conversation) {
                    $orderId = DB::table('orders')->where('code', substr($conversation->title, 6))
                        ->where('user_id', $conversation->sender_id)->where('seller_id', $conversation->receiver_id)->value('id');
                    if ($orderId) DB::table('conversations')->where('id', $conversation->id)->update(['order_id' => $orderId]);
                }
            });
    }

    public function down(): void
    {
        if (Schema::hasColumn('conversations', 'order_id')) {
            Schema::table('conversations', function (Blueprint $t) { $t->dropIndex(['order_id']); $t->dropColumn('order_id'); });
        }
        if (Schema::hasColumn('orders', 'assign_delivery_boy')) {
            Schema::table('orders', function (Blueprint $t) { $t->dropIndex(['assign_delivery_boy']); $t->dropColumn('assign_delivery_boy'); });
        }
    }
};
