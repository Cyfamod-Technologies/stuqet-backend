<?php
namespace App\Services;

use App\Models\Address;
use App\Models\Cart;
use App\Models\CombinedOrder;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FoodCheckout
{
    public function preview(Request $request): array
    {
        $request->validate(['delivery_option' => 'required|in:delivery,pickup,dine_in', 'address_id' => 'nullable|integer']);
        $cart = app(FoodCart::class); $lines = $cart->lines();
        abort_if($lines->isEmpty(), 422, 'Cart is empty.');
        abort_unless($lines->pluck('owner_id')->unique()->count() === 1, 409, 'different_vendor');
        $shop = Shop::where('user_id', $lines->first()->owner_id)->where('business_category', 'food')->firstOrFail();
        $address = $request->address_id ? Address::with(['country', 'state', 'city', 'area'])->where('user_id', auth()->id())->findOrFail($request->address_id) : null;
        if ($request->delivery_option === 'delivery') abort_unless($address && $address->country && $address->state && $address->city, 422, 'Choose a delivery address.');
        $subtotal = 0; $tax = 0; $modes = ['delivery', 'pickup', 'dine_in'];
        foreach ($lines as $line) {
            $selection = $cart->selection($line->product, array_merge($line->food_selection ?? [], ['delivery_option' => $request->delivery_option]));
            $cart->available($line->product, $line->quantity);
            $price = $cart->price($line->product, $selection);
            $subtotal += $price * $line->quantity;
            $tax += \App\Utility\CartUtility::tax_calculation($line->product, $price) * $line->quantity;
            $modes = array_values(array_intersect($modes, $line->product->food_meta['delivery_options'] ?? []));
        }
        $info = json_decode($shop->business_info ?? '{}', true) ?: [];
        $minimum = (float) ($info['food_settings']['min_order'] ?? (get_setting('minimum_order_amount_check') ? get_setting('minimum_order_amount') : 0));
        abort_if($subtotal < $minimum, 422, 'Order is below the vendor minimum.');
        $fee = $request->delivery_option === 'delivery' ? (float) $shop->shipping_cost : 0;
        return ['vendor' => ['id' => $shop->id, 'name' => $shop->name, 'logo' => \App\Support\ShopMedia::url($shop->logo), 'prepMinutes' => 0, 'arriveMinutes' => 0],
            'itemCount' => (int) $lines->sum('quantity'), 'modes' => $modes, 'mode' => $request->delivery_option,
            'address' => $address ? ['id' => $address->id, 'label' => $address->label ?? '', 'address' => $address->address, 'phone' => $address->phone, 'isDefault' => (bool) $address->set_default, 'countryId' => $address->country_id, 'country' => $address->country?->name ?? '', 'state' => $address->state?->name ?? '', 'city' => $address->city?->name ?? '', 'area' => $address->area?->name ?? '', 'postal_code' => $address->postal_code, 'stateId' => $address->state_id, 'cityId' => $address->city_id, 'areaId' => $address->area_id] : null,
            'phone' => $address?->phone ?? auth()->user()->phone, 'subtotal' => round($subtotal, 2), 'tax' => round($tax, 2), 'deliveryFee' => $fee, 'discount' => 0, 'total' => round($subtotal + $tax + $fee, 2),
            'payment_methods' => \App\Support\FoodPaymentMethods::available($shop)];
    }

    public function store(Request $request)
    {
        $request->validate(['payment_type' => 'required|in:paystack,wallet,cash_on_delivery', 'note' => 'nullable|string|max:1000']);
        return DB::transaction(function () use ($request) {
            User::whereKey(auth()->id())->lockForUpdate()->firstOrFail();
            Cart::where('user_id', auth()->id())->lockForUpdate()->get();
            $cart = app(FoodCart::class); $lines = $cart->lines();
            // Lock products/stocks and revalidate availability and prices inside the write transaction.
            foreach ($lines as $line) $line->setRelation('product', Product::with('stocks')->lockForUpdate()->findOrFail($line->product_id));
            $preview = $this->preview($request);
            abort_unless(in_array($request->payment_type, $preview['payment_methods'], true), 422, 'This payment method is unavailable.');
            // Reuse the selected saved address and the established order/invoice snapshot shape.
            $shipping = array_merge(['name' => auth()->user()->name, 'email' => auth()->user()->email,
                'address' => '', 'country' => '', 'state' => '', 'city' => '', 'postal_code' => '',
                'phone' => auth()->user()->phone], $preview['address'] ?? []);
            if (!empty($shipping['area'])) $shipping['address'] .= ', '.$shipping['area'];
            $combined = new CombinedOrder; $combined->user_id = auth()->id(); $combined->shipping_address = json_encode($shipping); $combined->grand_total = $preview['total']; $combined->save();
            $order = new Order; $order->user_id = auth()->id(); $order->seller_id = $lines->first()->owner_id; $order->combined_order_id = $combined->id;
            if (\Illuminate\Support\Facades\Schema::hasColumn('orders', 'shop_id')) $order->shop_id = $lines->first()->product->seller_shop?->id;
            $order->shipping_address = json_encode($shipping); $order->billing_address = $order->shipping_address; $order->delivery_option = $request->delivery_option;
            $order->shipping_type = $request->delivery_option === 'delivery' ? 'home_delivery' : $request->delivery_option;
            $order->payment_type = $request->payment_type; $order->payment_status = 'unpaid'; $order->delivery_status = 'pending';
            $order->grand_total = $preview['total']; $order->coupon_discount = 0; $order->additional_info = $request->note ?? '';
            $order->order_from = 'app'; $order->code = now()->format('Ymd-His').random_int(1000, 9999); $order->date = time();
            $order->status_history = [['status' => 'pending', 'label' => 'Order placed', 'at' => now()->toISOString()]]; $order->save();
            foreach ($lines as $index => $line) {
                $product = $line->product; $selection = $cart->selection($product, array_merge($line->food_selection ?? [], ['delivery_option' => $request->delivery_option]));
                $price = $cart->price($product, $selection); $cart->available($product, $line->quantity);
                if (($product->food_meta['stock_mode'] ?? 'limited') === 'limited') {
                    $remaining = $line->quantity;
                    foreach ($product->stocks()->lockForUpdate()->orderBy('id')->get() as $stock) { $take = min($remaining, $stock->qty); $stock->qty -= $take; $stock->save(); $remaining -= $take; if ($remaining <= 0) break; }
                    abort_if($remaining > 0, 422, 'insufficient_stock');
                }
                $detail = new OrderDetail; $detail->order_id = $order->id; $detail->seller_id = $product->user_id; $detail->product_id = $product->id;
                $detail->food_selection = $selection; $detail->variation = implode(' · ', array_filter(array_merge([$selection['size']], $selection['addons'])));
                $detail->price = $price * $line->quantity; $detail->tax = \App\Utility\CartUtility::tax_calculation($product, $price) * $line->quantity;
                $detail->shipping_cost = $index === 0 ? $preview['deliveryFee'] : 0; $detail->shipping_type = $order->shipping_type;
                $detail->quantity = $line->quantity; $detail->payment_status = 'unpaid'; $detail->delivery_status = 'pending'; $detail->save();
                $product->num_of_sale = (int) $product->num_of_sale + $line->quantity; $product->save();
            }
            if ($request->payment_type === 'wallet') {
                $paymentRequest = Request::create('/', 'POST', ['order_id' => $order->id, 'payment_type' => 'wallet']);
                $paymentRequest->setUserResolver(fn () => auth()->user());
                app(\App\Http\Controllers\Api\V2\CustomerPaymentController::class)->payOrder($paymentRequest);
            }
            Cart::whereIn('id', $lines->pluck('id'))->delete();
            return response()->json(['result' => true, 'combined_order_id' => $combined->id, 'order_ids' => [$order->id], 'payment' => ['required' => $request->payment_type === 'paystack', 'status' => $order->fresh()->payment_status]], 201);
        });
    }
}
