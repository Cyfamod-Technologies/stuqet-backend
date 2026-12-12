<?php
namespace App\Http\Controllers\Api\V2;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OrderInteractionController extends Controller
{
    private function order($id)
    {
        return Order::where(fn ($q) => $q->where('user_id', auth()->id())->orWhere('seller_id', auth()->id())->orWhere('assign_delivery_boy', auth()->id()))->findOrFail($id);
    }
    public function messages($id)
    {
        $order = $this->order($id);
        $conversation = Conversation::where('sender_id', $order->user_id)->where('receiver_id', $order->seller_id)->where('title', 'Order '.$order->code)->first();
        return response()->json(['vendor' => ['id' => $order->shop?->id, 'name' => $order->shop?->name ?? '', 'logo' => $order->shop ? uploaded_asset($order->shop->logo) : null], 'orderCode' => $order->code,
            'messages' => $conversation ? $conversation->messages()->orderBy('created_at')->get()->map(fn ($message) => ['id' => $message->id, 'mine' => (int) $message->user_id === (int) auth()->id(), 'text' => $message->message, 'createdAt' => $message->created_at->toISOString()]) : []]);
    }
    public function send(Request $request, $id)
    {
        $input = $request->validate(['text' => 'required|string|max:5000']);
        $order = $this->order($id);
        DB::transaction(function () use ($order, $input) {
            Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $conversation = Conversation::where('sender_id', $order->user_id)->where('receiver_id', $order->seller_id)->where('title', 'Order '.$order->code)->first();
            if (!$conversation) { $conversation = new Conversation; $conversation->sender_id = $order->user_id; $conversation->receiver_id = $order->seller_id; $conversation->title = 'Order '.$order->code; $conversation->save(); }
            $message = new Message; $message->conversation_id = $conversation->id; $message->user_id = auth()->id(); $message->message = strip_tags($input['text']); $message->save();
        });
        return response()->json(['result' => true], 201);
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
