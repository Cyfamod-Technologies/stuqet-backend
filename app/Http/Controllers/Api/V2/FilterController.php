<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Resources\V2\BrandCollection;
use App\Http\Resources\V2\CategoryCollection;
use App\Models\Brand;
use App\Models\Category;
use Cache;

class FilterController extends Controller
{
    public function categories()
    {
        //if you want to show base categories
        return Cache::remember('app.filter_categories', 86400, function () {
            return new CategoryCollection(Category::where('parent_id', 0)->get());
        });

        //if you want to show featured categories
        //return new CategoryCollection(Category::where('featured', 1)->get());
    }

    public function brands()
    {
        //show only top 20 brands
        return Cache::remember('app.filter_brands', 86400, function () {
            return new BrandCollection(Brand::where('top', 1)->limit(20)->get());
        });
    }


    public function facets(\Illuminate\Http\Request $request)
    {
        $query = \App\Support\PublicProductQuery::apply(filter_products(\App\Models\Product::query()), $request);
        if ($request->filled('category')) {
            $ids = \App\Support\PublicProductQuery::categoryIds($request->category);
            $query->where(fn ($q) => $q->whereIn('category_id', $ids)->orWhereHas('categories', fn ($c) => $c->whereIn('categories.id', $ids)));
        }
        $products = $query->get();
        $brandCounts = $products->groupBy('brand_id')->map->count();
        $shopCounts = $products->groupBy(fn ($p) => $p->user_id.':'.$p->listing_type)->map->count();
        return response()->json([
            'brands' => \App\Models\Brand::whereIn('id', $brandCounts->keys())->where('name', 'not like', 'Demo %')->get()->map(fn ($brand) => [
                'value' => $brand->slug, 'label' => $brand->name, 'count' => $brandCounts[$brand->id],
            ]),
            'shops' => \App\Models\Shop::whereIn('user_id', $products->pluck('user_id'))->where('verification_status', 1)->get()->filter(fn ($shop) => isset($shopCounts[$shop->user_id.':'.$shop->business_category]))->values()->map(fn ($shop) => [
                'value' => $shop->slug, 'label' => $shop->name, 'count' => $shopCounts[$shop->user_id.':'.$shop->business_category],
            ]),
            'price_max' => (float) $products->max('unit_price'),
        ]);
    }
}
