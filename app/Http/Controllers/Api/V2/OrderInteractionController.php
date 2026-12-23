<?php
namespace App\Http\Controllers\Api\V2;

use App\Models\Order;
use App\Services\OrderChat;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OrderInteractionController extends Controller
{
    /** The customer, the vendor or the assigned rider of the order (vendor apps use /seller/orders/{id}/messages). */
    private function order($id)
    {
        return Order::where(fn ($q) => $q->where('user_id', auth()->id())->orWhere('seller_id', auth()->id())->orWhere('assign_delivery_boy', auth()->id()))->findOrFail($id);
    }

    /** GET /api/v2/orders/{id}/messages: the order chat with the vendor. */
    public function messages($id, OrderChat $chat)
    {
        return response()->json($chat->thread($this->order($id), auth()->user()));
    }

    /** POST /api/v2/orders/{id}/messages {text}: send a message to the vendor. */
    public function send(Request $request, $id, OrderChat $chat)
    {
        $input = $request->validate(['text' => 'required|string|max:5000']);
        $message = $chat->send($this->order($id), auth()->user(), $input['text']);
        return response()->json(['result' => true, 'id' => $message->id], 201);
    }

    public function review(Request $request, $id)
    {
        $request->validate(['rating' => 'required|integer|between:1,5', 'comment' => 'required|string|max:5000']);
        return DB::transaction(function () use ($request, $id) {
            $order = Order::where('user_id', auth()->id())->lockForUpdate()->findOrFail($id);
            abort_unless($order->delivery_status === 'delivered', 422, 'Only delivered orders can be reviewed.');
            abort_if($order->orderDetails()->where('reviewed', 0)->doesntExist(), 422, 'This order is already reviewed.');
            foreach ($order->orderDetails as $line) {
                if (!$line->product || \App\Models\Review::where('user_id', auth()->id())->where('product_id', $line->product_id)->exists()) continue;
                $input = Request::create('/', 'POST', ['product_id' => $line->product_id, 'rating' => $request->rating, 'comment' => $request->comment]);
                app(ReviewController::class)->submit($input);
            }
            $order->orderDetails()->update(['reviewed' => 1]);
            return response()->json(['result' => true]);
        });
    }
}
