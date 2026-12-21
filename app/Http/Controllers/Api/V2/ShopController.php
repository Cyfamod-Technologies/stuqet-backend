<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Resources\V2\ProductCollection;
use App\Http\Resources\V2\ProductMiniCollection;
use App\Http\Resources\V2\ShopCollection;
use App\Http\Resources\V2\ShopDetailsCollection;
use App\Models\Product;
use App\Models\Shop;
use Illuminate\Http\Request;
use App\Utility\SearchUtility;
use Cache;
use App\Http\Resources\V2\ShopPublicResource;
use App\Support\PublicProductQuery;

class ShopController extends Controller
{
    public function index(Request $request)
    {
        $shop_query = Shop::withCount(['products' => fn ($q) => \App\Support\PublicProductQuery::apply(filter_products($q->whereColumn('products.listing_type', 'shops.business_category')), $request), 'followers'])->withExists(['followers as is_following' => fn ($query) => $query->where('user_id', auth()->id() ?? 0)]);

        $request->validate(['business_category' => 'nullable|in:food,product,service', 'school_id' => 'nullable|integer|min:1', 'per_page' => 'nullable|integer|min:1|max:50']);
        if ($request->filled('business_category')) $shop_query->where('business_category', $request->business_category);
        if ($request->filled('school_id')) $shop_query->where('school_id', $request->school_id);
        if ($request->filled('search')) $request->merge(['name' => $request->search]);
        if ($request->name != null && $request->name != "") {
            $shop_query->where("name", 'like', "%{$request->name}%");
            SearchUtility::store($request->name);
        }

        return ShopPublicResource::collection($shop_query->with('school')->where('shops.verification_status', 1)->paginate(PublicProductQuery::pageSize($request)));

        //remove this , this is for testing
        //return new ShopCollection($shop_query->paginate(10));
    }

    public function info($id)
    {
        $query = Shop::where('shops.verification_status', 1)->with('school')->withCount(['followers', 'products' => fn ($q) => \App\Support\PublicProductQuery::apply(filter_products($q->whereColumn('products.listing_type', 'shops.business_category')), request())]);
        $shop = ctype_digit((string) $id) ? $query->findOrFail($id) : $query->where('slug', $id)->firstOrFail();
        $shop->is_following = auth()->check() && $shop->followers()->where('user_id', auth()->id())->exists();
        return new ShopPublicResource($shop);
    }

    public function shopOfUser($id)
    {
        return new ShopCollection(Shop::where('user_id', $id)->where('verification_status', 1)->get());
    }

    private function shopProducts($id, string $mode)
    {
        $shop = Shop::where('verification_status', 1)->findOrFail($id);
        $query = Product::where('user_id', $shop->user_id)->where('listing_type', $shop->business_category)->where('published', 1);
        if ($mode === 'featured') $query->where('seller_featured', 1);
        $query->orderBy($mode === 'top' ? 'num_of_sale' : 'created_at', 'desc');
        return new ProductMiniCollection(PublicProductQuery::apply(filter_products($query), request())->paginate(PublicProductQuery::pageSize(request())));
    }
    public function allProducts($id) { return $this->shopProducts($id, 'all'); }
    public function topSellingProducts($id) { return $this->shopProducts($id, 'top'); }
    public function featuredProducts($id) { return $this->shopProducts($id, 'featured'); }
    public function newProducts($id) { return $this->shopProducts($id, 'new'); }

    public function brands($id)
    {
    }
}
