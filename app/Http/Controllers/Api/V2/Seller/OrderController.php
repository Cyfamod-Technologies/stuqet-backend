<?php

namespace App\Http\Controllers\Api\V2\Seller;

use App\Http\Resources\V2\Seller\OrderCollection;
use App\Http\Resources\V2\Seller\OrderDetailResource;
use App\Http\Resources\V2\Seller\OrderItemResource;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Services\OrderService ;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function getOrderList(Request $request)
    {
        abort_unless($request->user()?->user_type === 'seller', 403);
        $filters = $request->validate([
            'payment_status' => 'nullable|in:paid,unpaid',
            'delivery_status' => 'nullable|in:pending,confirmed,ready_to_deliver,picked_up,on_the_way,delivered,cancelled',
            'search' => 'nullable|string|max:255', 'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d',
        ]);
        if (!empty($filters['from']) && !empty($filters['to']) && $filters['to'] < $filters['from']) {
            throw \Illuminate\Validation\ValidationException::withMessages(['to' => 'The end date must be on or after the start date.']);
        }
        $order_query = Order::with(['orderDetails.product'])->where('seller_id', $request->user()->id);
        if (!empty($filters['payment_status'])) $order_query->where('payment_status', $filters['payment_status']);
        if (!empty($filters['delivery_status'])) $order_query->where('delivery_status', $filters['delivery_status']);
        if (!empty($filters['search'])) $order_query->where(function ($query) use ($filters) {
            $query->where('code', 'like', '%'.$filters['search'].'%')->orWhere('shipping_address', 'like', '%'.$filters['search'].'%');
        });
        if (!empty($filters['from'])) $order_query->whereDate('created_at', '>=', $filters['from']);
        if (!empty($filters['to'])) $order_query->whereDate('created_at', '<=', $filters['to']);
        $orders = $order_query->orderByDesc('created_at')->orderByDesc('id')->paginate(10);
        return new OrderCollection($orders);
    }

    public function getOrderDetails($id)
    {
        $order = Order::with('orderDetails.product')->where('seller_id', auth()->id())->findOrFail($id);
        $order_detail = collect([$order]);
        return  OrderDetailResource::collection($order_detail);
    }

    public function getOrderItems($id)
    {
        $order_id = Order::select('id')->where('seller_id', auth()->id())->findOrFail($id);
        $order_query = OrderDetail::where('order_id', $order_id->id);

        return  OrderItemResource::collection($order_query->get());
    }

    private function updateStatus(Request $request, string $kind)
    {
        abort_unless($request->user()?->user_type === 'seller' && !$request->user()->banned, 403, 'An active seller account is required.');
        $allowed = $kind === 'delivery' ? 'pending,confirmed,ready_to_deliver,picked_up,on_the_way,delivered,cancelled' : 'paid,unpaid';
        $input = $request->validate(['order_id' => 'required|integer', 'status' => 'required|in:'.$allowed]);
        return \Illuminate\Support\Facades\DB::transaction(function () use ($request, $kind, $input) {
            $order = Order::where('seller_id', $request->user()->id)->lockForUpdate()->findOrFail($input['order_id']);
            $field = $kind.'_status';
            if ($order->$field === $input['status']) return response()->json(['result' => true, 'message' => 'Status is already up to date']);
            if ($order->delivery_status === 'cancelled' || ($kind === 'delivery' && $order->delivery_status === 'delivered')) {
                throw \Illuminate\Validation\ValidationException::withMessages(['status' => 'This order is closed and cannot be changed.']);
            }
            $service = app(OrderService::class);
            if ($kind === 'delivery') $service->handle_delivery_status($request);
            else $service->handle_payment_status($request);
            return response()->json(['result' => true, 'message' => 'Order status updated']);
        });
    }

    public function update_delivery_status(Request $request)
    {
        return $this->updateStatus($request, 'delivery');
    }

    public function update_payment_status(Request $request)
    {
        return $this->updateStatus($request, 'payment');
    }
}
