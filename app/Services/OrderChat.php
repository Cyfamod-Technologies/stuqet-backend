<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Customer <-> vendor chat about one order. One conversation per order: the customer is
 * the sender, the vendor (seller user) the receiver, linked by conversations.order_id.
 * The vendor also sees it in GET /seller/conversations; admins monitor it under
 * Support > Order Conversations.
 */
class OrderChat
{
    public function conversation(Order $order): ?Conversation
    {
        return Conversation::where('order_id', $order->id)->first()
            ?? Conversation::whereNull('order_id')->where('sender_id', $order->user_id)
                ->where('receiver_id', $order->seller_id)->where('title', $this->title($order))->first();
    }

    /** The thread as the viewer sees it; opening it marks it read for them. */
    public function thread(Order $order, User $viewer): array
    {
        $conversation = $this->conversation($order);
        if ($conversation) {
            if ((int) $viewer->id === (int) $conversation->sender_id) $conversation->sender_viewed = 1;
            if ((int) $viewer->id === (int) $conversation->receiver_id) $conversation->receiver_viewed = 1;
            if (!$conversation->order_id) $conversation->order_id = $order->id;
            if ($conversation->isDirty()) $conversation->saveQuietly();
        }
        $shop = $order->shop;
        $customer = $order->user;
        return [
            'orderId' => $order->id,
            'orderCode' => $order->code,
            'vendor' => ['id' => $shop?->id, 'name' => $shop?->name ?? '', 'logo' => $shop ? uploaded_asset($shop->logo) : null],
            'customer' => ['id' => $customer?->id, 'name' => $customer?->name ?? ''],
            'messages' => $conversation
                ? $conversation->messages()->orderBy('created_at')->orderBy('id')->get()->map(fn (Message $message) => [
                    'id' => $message->id,
                    'mine' => (int) $message->user_id === (int) $viewer->id,
                    'sender' => $this->role($order, (int) $message->user_id),
                    'text' => $message->message,
                    'createdAt' => optional($message->created_at)->toISOString(),
                ])->values()
                : [],
        ];
    }

    /** Adds a message from the customer or the vendor of the order. */
    public function send(Order $order, User $author, string $text): Message
    {
        return DB::transaction(function () use ($order, $author, $text) {
            Order::withoutGlobalScopes()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $conversation = $this->conversation($order) ?? new Conversation;
            if (!$conversation->exists) {
                $conversation->sender_id = $order->user_id;
                $conversation->receiver_id = $order->seller_id;
                $conversation->title = $this->title($order);
            }
            $conversation->order_id = $order->id;
            // The other side gets it as unread.
            $fromCustomer = (int) $author->id === (int) $order->user_id;
            $conversation->sender_viewed = $fromCustomer ? 1 : 0;
            $conversation->receiver_viewed = $fromCustomer ? 0 : 1;
            $conversation->save();
            $conversation->touch();

            $message = new Message;
            $message->conversation_id = $conversation->id;
            $message->user_id = $author->id;
            $message->message = strip_tags($text);
            $message->save();
            return $message;
        });
    }

    public function role(Order $order, int $userId): string
    {
        if ($userId === (int) $order->user_id) return 'customer';
        if ($userId === (int) $order->seller_id) return 'vendor';
        if ($order->assign_delivery_boy && $userId === (int) $order->assign_delivery_boy) return 'rider';
        return 'admin';
    }

    private function title(Order $order): string
    {
        return 'Order '.$order->code;
    }
}
