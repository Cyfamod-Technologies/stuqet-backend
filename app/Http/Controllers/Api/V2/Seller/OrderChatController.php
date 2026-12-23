<?php

namespace App\Http\Controllers\Api\V2\Seller;

use App\Models\Order;
use App\Services\OrderChat;
use Illuminate\Http\Request;

/**
 * Vendor side of the order chat. Orders are limited to the seller and, through the
 * seller_platform scope, to the shop of the current token (Stuqet or Stufood).
 */
class OrderChatController extends Controller
{
    private function order($id): Order
    {
        return Order::where('seller_id', auth()->id())->findOrFail($id);
    }

    /** GET /api/v2/seller/orders/{id}/messages */
    public function index($id, OrderChat $chat)
    {
        return response()->json($chat->thread($this->order($id), auth()->user()));
    }

    /** POST /api/v2/seller/orders/{id}/messages {text} */
    public function store(Request $request, $id, OrderChat $chat)
    {
        $input = $request->validate(['text' => 'required|string|max:5000']);
        $message = $chat->send($this->order($id), auth()->user(), $input['text']);
        return response()->json(['result' => true, 'id' => $message->id], 201);
    }
}
