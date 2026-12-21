<?php
namespace App\Services;

use App\Models\Cart;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\Support\FoodAvailability;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FoodCart
{
    public function lines() { return Cart::with(['product.user.shops'])->where('user_id', auth()->id())->whereHas('product', fn ($q) => $q->where('listing_type', 'food'))->get(); }

    public function selection(Product $product, array $input): array
    {
        $meta = $product->food_meta ?? [];
        $sizes = collect($meta['sizes'] ?? []); $addons = collect($meta['addons'] ?? []);
        $size = $input['size'] ?? null;
        if ($sizes->isNotEmpty() && !$sizes->contains('name', $size)) throw ValidationException::withMessages(['size' => 'Choose a valid dish size.']);
        if ($size && !$sizes->contains('name', $size)) throw ValidationException::withMessages(['size' => 'Unknown dish size.']);
        $selected = array_values(array_unique($input['addons'] ?? []));
        foreach ($selected as $name) if (!$addons->contains('name', $name)) throw ValidationException::withMessages(['addons' => 'Unknown dish add-on.']);
        $mode = $input['delivery_option'] ?? ($meta['delivery_options'][0] ?? 'delivery');
        if (!in_array($mode, $meta['delivery_options'] ?? [], true)) throw ValidationException::withMessages(['delivery_option' => 'This fulfilment mode is unavailable.']);
        return ['size' => $size, 'addons' => $selected, 'note' => trim($input['note'] ?? ''), 'delivery_option' => $mode];
    }

    public function price(Product $product, array $selection): float
    {
        $meta = $product->food_meta ?? [];
        $price = (float) $product->unit_price;
        if ($selection['size']) $price = (float) collect($meta['sizes'] ?? [])->firstWhere('name', $selection['size'])['price'];
        foreach ($selection['addons'] as $name) $price += (float) collect($meta['addons'] ?? [])->firstWhere('name', $name)['price'];
        return round($price, 2);
    }

    public function available(Product $product, int $quantity): void
    {
        $availability = app(FoodAvailability::class)->forProduct($product);
        abort_unless($product->published && $product->approved && ($availability['is_available'] ?? false), 422, 'food_unavailable');
        $settings = json_decode($product->seller_shop?->business_info ?? '{}', true) ?: [];
        abort_if(($settings['food_settings']['accepting_orders'] ?? true) === false, 422, 'vendor_closed');
        $meta = $product->food_meta ?? [];
        if (($meta['stock_mode'] ?? 'limited') === 'limited' && $product->stocks->sum('qty') < $quantity) abort(422, 'insufficient_stock');
    }

    public function add(Request $request)
    {
        $input = $request->validate(['id' => 'required|integer', 'quantity' => 'required|integer|between:1,99', 'size' => 'nullable|string|max:100', 'addons' => 'sometimes|array|max:30', 'addons.*' => 'string|max:100', 'note' => 'nullable|string|max:1000', 'delivery_option' => 'nullable|in:delivery,pickup,dine_in', 'replace' => 'sometimes|boolean']);
        return DB::transaction(function () use ($input) {
            User::whereKey(auth()->id())->lockForUpdate()->firstOrFail();
            $product = Product::where('listing_type', 'food')->lockForUpdate()->findOrFail($input['id']);
            $other = Cart::where('user_id', auth()->id())->where(fn ($q) => $q->where('owner_id', '!=', $product->user_id)->orWhereHas('product', fn ($q) => $q->where('listing_type', '!=', 'food')->orWhereNull('listing_type')))->exists();
            if ($other && empty($input['replace'])) return response()->json(['result' => false, 'code' => 'different_vendor', 'message' => 'Start a new cart to order from this vendor.'], 409);
            if ($other) Cart::where('user_id', auth()->id())->delete();
            $selection = $this->selection($product, $input);
            $identity = hash('sha256', json_encode($selection));
            $line = Cart::where('user_id', auth()->id())->where('product_id', $product->id)->where('variation', 'food:'.$identity)->first() ?? new Cart;
            $quantity = ($line->exists ? $line->quantity : 0) + $input['quantity'];
            $otherQuantity = Cart::where('user_id', auth()->id())->where('product_id', $product->id)->when($line->exists, fn ($q) => $q->where('id', '!=', $line->id))->sum('quantity');
            $this->available($product, $quantity + $otherQuantity);
            $line->user_id = auth()->id(); $line->product_id = $product->id; $line->owner_id = $product->user_id;
            $line->variation = 'food:'.$identity; $line->food_selection = $selection; $line->quantity = $quantity;
            $line->price = $this->price($product, $selection); $line->tax = \App\Utility\CartUtility::tax_calculation($product, $line->price);
            $line->shipping_cost = 0; $line->discount = 0; $line->status = 1; $line->save();
            return response()->json(['result' => true, 'food_cart' => $this->view()]);
        });
    }

    public function update(Request $request)
    {
        $input = $request->validate(['id' => 'required|integer', 'quantity' => 'sometimes|integer|between:1,99', 'note' => 'sometimes|nullable|string|max:1000']);
        return DB::transaction(function () use ($input) {
        User::whereKey(auth()->id())->lockForUpdate()->firstOrFail();
        $line = Cart::where('user_id', auth()->id())->lockForUpdate()->findOrFail($input['id']);
        $line->setRelation('product', Product::lockForUpdate()->findOrFail($line->product_id));
        $selection = $line->food_selection;
        if (array_key_exists('note', $input)) $selection['note'] = trim($input['note'] ?? '');
        $selection = $this->selection($line->product, $selection);
        $quantity = $input['quantity'] ?? $line->quantity; $otherQuantity = Cart::where('user_id', auth()->id())->where('product_id', $line->product_id)->where('id', '!=', $line->id)->sum('quantity');
        $this->available($line->product, $quantity + $otherQuantity);
        $line->variation = 'food:'.hash('sha256', json_encode($selection)); $line->food_selection = $selection; $line->quantity = $quantity; $line->price = $this->price($line->product, $selection); $line->tax = \App\Utility\CartUtility::tax_calculation($line->product, $line->price); $line->save();
        return response()->json(['result' => true, 'food_cart' => $this->view()]);
        });
    }

    public function view(): array
    {
        $lines = $this->lines(); $groups = [];
        foreach ($lines->groupBy('owner_id') as $owner => $items) {
            $shop = Shop::where('user_id', $owner)->where('business_category', 'food')->first();
            $subtotal = $items->sum(fn ($line) => $this->price($line->product, $this->selection($line->product, $line->food_selection ?? [])) * $line->quantity);
            $tax = $items->sum(fn ($line) => \App\Utility\CartUtility::tax_calculation($line->product, $this->price($line->product, $this->selection($line->product, $line->food_selection ?? []))) * $line->quantity);
            $groups[] = ['vendor' => ['id' => $shop?->id, 'name' => $shop?->name ?? '', 'logo' => $shop ? \App\Support\ShopMedia::url($shop->logo) : null, 'prepMinutes' => 0, 'arriveMinutes' => 0],
                'items' => $items->map(fn ($line) => ['id' => $line->id, 'dishId' => $line->product_id, 'name' => $line->product->name, 'image' => uploaded_asset($line->product->thumbnail_img),
                    'variation' => implode(' · ', array_filter(array_merge([$line->food_selection['size'] ?? null], $line->food_selection['addons'] ?? []))), 'quantity' => (int) $line->quantity,
                    'unitPrice' => $this->price($line->product, $this->selection($line->product, $line->food_selection ?? [])), 'lineTotal' => $this->price($line->product, $this->selection($line->product, $line->food_selection ?? [])) * $line->quantity,
                    'note' => $line->food_selection['note'] ?? null])->values(),
                'subtotal' => $subtotal, 'deliveryFee' => (float) $shop?->shipping_cost, 'discount' => 0, 'tax' => $tax, 'total' => $subtotal + $tax + (float) $shop?->shipping_cost, 'coupon' => null];
        }
        return ['groups' => $groups, 'count' => (int) $lines->sum('quantity')];
    }
}
