<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Services\OrderChat;
use Illuminate\Http\Request;

/**
 * Admin > Support > Order Conversations: read-only monitor of the customer <-> vendor
 * chats about orders (conversations with an order_id). Product conversations stay on
 * Support > Product Conversations.
 */
class OrderConversationController extends Controller
{
    public function __construct()
    {
        $this->middleware(['permission:view_all_product_conversations']);
    }

    public function index(Request $request)
    {
        $search = trim((string) $request->input('search', ''));
        $platform = in_array($request->input('platform'), ['food', 'product'], true) ? $request->input('platform') : null;

        $conversations = Conversation::whereNotNull('order_id')
            ->with(['sender', 'receiver', 'order.shop'])
            ->withCount('messages')
            ->withMax('messages', 'created_at')
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->whereHas('order', fn ($o) => $o->withoutGlobalScopes()->where('code', 'like', "%{$search}%"))
                        ->orWhereHas('sender', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))
                        ->orWhereHas('order.shop', fn ($s) => $s->where('name', 'like', "%{$search}%"));
                });
            })
            ->when($platform, fn ($query) => $query->whereHas('order.shop', fn ($s) => $s->where('business_category', $platform)))
            ->orderByDesc('updated_at')
            ->paginate(15)
            ->appends($request->only('search', 'platform'));

        return view('backend.support.order_conversations.index', compact('conversations', 'search', 'platform'));
    }

    public function show($id, OrderChat $chat)
    {
        $conversation = Conversation::whereNotNull('order_id')->with(['order.shop', 'order.user', 'messages.user'])->findOrFail(decrypt($id));
        $order = $conversation->order;
        $messages = $conversation->messages->sortBy([['created_at', 'asc'], ['id', 'asc']])->values();

        return view('backend.support.order_conversations.show', compact('conversation', 'order', 'messages', 'chat'));
    }
}
