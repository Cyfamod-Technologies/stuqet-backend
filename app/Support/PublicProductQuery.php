<?php

namespace App\Support;

use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class PublicProductQuery
{
    public static function apply(Builder $query, Request $request): Builder
    {
        $input = $request->validate([
            'listing_type' => 'nullable|in:food,product,service', 'school_id' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:50', 'available_now' => 'nullable|boolean',
            'delivery_option' => 'nullable|in:delivery,pickup,dine_in',
        ]);
        if (!empty($input['listing_type'])) $query->where('listing_type', $input['listing_type']);
        if (!empty($input['school_id'])) {
            $school = $input['school_id'];
            $query->where(fn ($q) => $q->where('school_id', $school)->orWhereHas('user.shop', fn ($q) => $q->where('school_id', $school)));
        }
        if (!empty($input['delivery_option'])) $query->whereJsonContains('food_meta->delivery_options', $input['delivery_option']);
        if (!empty($input['available_now'])) {
            // Eligibility is resolved before pagination, including scheduled overnight slots.
            $ids = [];
            (clone $query)->reorder()->with('stocks')->chunkById(200, function ($products) use (&$ids) {
                foreach ($products as $product) if (app(FoodAvailability::class)->forProduct($product)['is_available'] ?? false) $ids[] = $product->id;
            });
            $query->whereIn('products.id', $ids);
        }
        return $query->with(['user.shop.school', 'school', 'stocks', 'reviews', 'main_category']);
    }

    public static function pageSize(Request $request): int
    {
        return min(50, max(1, (int) $request->input('per_page', 10)));
    }

    public static function summary(Product $product): array
    {
        $shop = $product->user?->shop;
        $school = $product->school ?? $shop?->school;
        return [
            'is_favourite' => auth()->check() && $product->wishlists()->where('user_id', auth()->id())->exists(),
            'school' => $school ? ['id' => $school->id, 'name' => $school->name, 'code' => $school->code] : null,
            'shop' => $shop ? ['id' => $shop->id, 'slug' => $shop->slug, 'name' => $shop->name, 'logo' => uploaded_asset($shop->logo)] : null,
            'price_value' => (float) home_discounted_base_price($product, false),
            'stroked_price_value' => (float) home_base_price($product, false),
        ];
    }
}
