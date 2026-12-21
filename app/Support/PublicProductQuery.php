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
        if (($input['listing_type'] ?? null) === 'product') {
            $query->where('products.name', 'not like', 'Demo %')->where('products.name', 'not like', 'QA-%');
        }
        $request->validate(['rating' => 'nullable|numeric|min:0|max:5', 'in_stock' => 'nullable|boolean',
            'collection' => 'nullable|in:todays-deals,flash-deals,best-sellers,new']);
        if ($request->filled('rating')) $query->where('rating', '>=', $request->rating);
        if ($request->boolean('in_stock')) $query->whereHas('stocks', fn ($q) => $q->where('qty', '>', 0));
        if ($request->filled('shops')) {
            $shops = array_filter(explode(',', $request->shops));
            $query->whereHas('user.shops', fn ($q) => $q->whereColumn('shops.business_category', 'products.listing_type')->where(fn ($q) => $q->whereIn('slug', $shops)->orWhereIn('id', array_filter($shops, 'ctype_digit'))));
        }
        if ($request->collection === 'todays-deals') $query->where('todays_deal', 1)->where('discount', '>', 0)
            ->where(fn ($q) => $q->whereNull('discount_start_date')->orWhere('discount_start_date', '<=', time()))
            ->where(fn ($q) => $q->whereNull('discount_end_date')->orWhere('discount_end_date', '>=', time()));
        if ($request->collection === 'flash-deals') $query->where('products.discount', '>', 0)
            ->where(fn ($q) => $q->whereNull('discount_start_date')->orWhere('discount_start_date', '<=', time()))
            ->where(fn ($q) => $q->whereNull('discount_end_date')->orWhere('discount_end_date', '>=', time()))
            ->whereHas('flash_deal_products', fn ($q) => $q->whereHas('flash_deal', fn ($deal) => $deal->where('status', 1)->where('start_date', '<=', time())->where('end_date', '>=', time())));
        if ($request->collection === 'best-sellers') $query->reorder()->orderByDesc('num_of_sale');

        if (!empty($input['school_id'])) {
            $school = $input['school_id'];
            $query->where(fn ($q) => $q->where('school_id', $school)->orWhereHas('user.shops', fn ($q) => $q->whereColumn('shops.business_category', 'products.listing_type')->where('school_id', $school)));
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
        return $query->with(['user.shops.school', 'school', 'stocks', 'reviews', 'main_category']);
    }

    public static function similarIds(Builder $query, string $term): array
    {
        $term = strtolower(trim($term));
        if (strlen($term) < 4 || strlen($term) > 40 || str_contains($term, ' ')) return [];
        return $query->limit(500)->get(['products.id', 'products.name'])->filter(function ($product) use ($term) {
            foreach (preg_split('/[^a-z0-9]+/', strtolower($product->name)) as $word) {
                if ($word && abs(strlen($word) - strlen($term)) <= 2 && levenshtein($word, $term) <= (strlen($term) > 5 ? 2 : 1)) return true;
            }
            return false;
        })->pluck('id')->all();
    }

    public static function categoryIds(string $selection): array
    {
        $values = array_filter(explode(',', $selection));
        if (!$values) return [];
        $ids = \App\Models\Category::where(function ($q) use ($values) {
            $q->whereIn('slug', $values)->orWhereIn('id', array_filter($values, 'ctype_digit'));
        })->pluck('id')->all();
        $all = $ids;
        while ($ids) {
            $ids = \App\Models\Category::whereIn('parent_id', $ids)->whereNotIn('id', $all)->pluck('id')->all();
            $all = array_merge($all, $ids);
        }
        return $all;
    }

    public static function pageSize(Request $request): int
    {
        return min(50, max(1, (int) $request->input('per_page', 10)));
    }

    public static function summary(Product $product): array
    {
        $shop = $product->seller_shop;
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
