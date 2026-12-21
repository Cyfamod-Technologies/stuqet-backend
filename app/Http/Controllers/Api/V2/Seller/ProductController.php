<?php

namespace App\Http\Controllers\Api\V2\Seller;

use App\Http\Requests\ApiSellerProductRequest;
use App\Http\Resources\V2\Seller\AttributeCollection;
use App\Http\Resources\V2\Seller\BrandCollection;
use Illuminate\Http\Request;

use App\Http\Resources\V2\Seller\CategoriesCollection;
use App\Http\Resources\V2\Seller\ColorCollection;
use App\Http\Resources\V2\Seller\ProductCollection;
use App\Http\Resources\V2\Seller\ProductDetailsCollection;
use App\Http\Resources\V2\Seller\ProductReviewCollection;
use App\Http\Resources\V2\Seller\TaxCollection;
use App\Models\Attribute;
use App\Models\Brand;
use App\Models\Cart;
use App\Models\Category;
use App\Models\Color;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductTax;
use App\Models\ProductTranslation;
use App\Models\Review;
use App\Models\Tax;
use Artisan;

use App\Services\ProductFlashDealService;
use App\Services\ProductService;
use App\Services\ProductStockService;
use App\Services\ProductTaxService;
use App\Services\FrequentlyBoughtProductService;

class ProductController extends Controller
{
    protected $productService;
    protected $productTaxService;
    protected $productFlashDealService;
    protected $productStockService;
    protected $frequentlyBoughtProductService;

    public function __construct(
        ProductService $productService,
        ProductTaxService $productTaxService,
        ProductFlashDealService $productFlashDealService,
        ProductStockService $productStockService,
        FrequentlyBoughtProductService $frequentlyBoughtProductService
    ) {
        $this->productService = $productService;
        $this->productTaxService = $productTaxService;
        $this->productFlashDealService = $productFlashDealService;
        $this->productStockService = $productStockService;
        $this->frequentlyBoughtProductService = $frequentlyBoughtProductService;
    }

    public function index(Request $request)
    {
        abort_unless($request->user()->user_type === 'seller', 403);
        $filters = $request->validate(['listing_type' => 'nullable|in:product,food,service', 'search' => 'nullable|string|max:255', 'published' => 'nullable|boolean', 'availability' => 'nullable|in:sold_out,scheduled,always', 'per_page' => 'nullable|integer|between:1,50']);
        $products = Product::where('user_id', auth()->user()->id)->where('digital', 0)->where('auction_product', 0)->where('wholesale_product', 0)->orderBy('created_at', 'desc');
        $products->with('stocks');
        if (!empty($filters['listing_type'])) {
            $products->where('listing_type', $filters['listing_type']);
        }
        if (!empty($filters['search'])) {
            $products->where('name', 'like', '%'.$filters['search'].'%');
        }
        $counts = ['all' => (clone $products)->count(), 'published' => (clone $products)->where('published', 1)->count(), 'unpublished' => (clone $products)->where('published', 0)->count()];
        $soldOutIds = [];
        (clone $products)->where('listing_type', 'food')->reorder()->chunkById(200, function ($rows) use (&$soldOutIds) { foreach ($rows as $row) if ((app(\App\Support\FoodAvailability::class)->forProduct($row)['status'] ?? '') === 'sold_out') $soldOutIds[] = $row->id; });
        $counts['sold_out'] = count($soldOutIds);
        foreach (['scheduled', 'always'] as $state) $counts[$state] = (clone $products)->where('listing_type', 'food')->where('food_meta->availability_mode', $state)->count();
        if (array_key_exists('published', $filters) && $filters['published'] !== null) $products->where('published', $filters['published']);
        if (($filters['availability'] ?? null) === 'sold_out') $products->whereIn('id', $soldOutIds);
        elseif (!empty($filters['availability'])) $products->where('listing_type', 'food')->where('food_meta->availability_mode', $filters['availability']);
        $products = $products->paginate($filters['per_page'] ?? 10);
        return (new ProductCollection($products))->additional(['filter_counts' => $counts]);
        return new ProductCollection($products);
    }

    public function getCategory(Request $request)
    {
        $request->validate(['listing_type' => 'nullable|in:food,product,service']);
        $listingType = $request->listing_type ?: $request->user()?->shop?->business_category;
        if (in_array($listingType, ['food', 'product', 'service'], true)) {
            $all = Category::where('digital', 0)->where('listing_type', $listingType)->when($listingType === 'product', fn ($q) => $q->where('name', 'not like', 'Demo %'))->get();
            $tree = function ($parent, array $visited = []) use (&$tree, $all) {
                return $all->where('parent_id', $parent)->reject(fn ($c) => in_array($c->id, $visited))->map(function ($c) use ($tree, $visited) {
                    $children = $tree($c->id, [...$visited, $c->id]);
                    $c->setRelation('childrenCategories', $children);
                    $c->setRelation('categories', $children);
                    return $c;
                })->values();
            };
            $roots = $all->filter(fn ($c) => !$all->contains('id', $c->parent_id));
            foreach ($roots as $root) {
                $children = $tree($root->id, [$root->id]);
                $root->setRelation('childrenCategories', $children);
                $root->setRelation('categories', $children);
            }
            return CategoriesCollection::collection($roots->values());
        }
        $categories = Category::where('parent_id', 0)
            ->where('digital', 0)
            ->with('childrenCategories')
            ->get();
        return CategoriesCollection::collection($categories);
    }

    public function getBrands()
    {
        $brands = Brand::where('name', 'not like', 'Demo %')->get();

        return BrandCollection::collection($brands);
    }
    public function getTaxes()
    {
        $taxes = Tax::where('tax_status', 1)->get();

        return TaxCollection::collection($taxes);
    }
    public function getAttributes()
    {
        $attributes = Attribute::with('attribute_values')->get();

        return AttributeCollection::collection($attributes);
    }
    public function getColors()
    {
        $colors = Color::orderBy('name', 'asc')->get();

        return ColorCollection::collection($colors);
    }


    public function store(ApiSellerProductRequest $request)
    {
        if (addon_is_activated('seller_subscription')) {
            if (!seller_package_validity_check(auth()->user()->id)) {
                return $this->failed(translate('Please upgrade your package.'));
            }
        }

        if (auth()->user()->user_type != 'seller') {
            return $this->failed(translate('Unauthenticated User.'));
        }

        $request->merge(['added_by' => 'seller', 'featured' => 0, 'todays_deal' => 0]);
        $product = $this->productService->store($request->except([
            '_token', 'sku', 'choice', 'tax_id', 'tax', 'tax_type', 'flash_deal_id', 'flash_discount', 'flash_discount_type'
        ]));
        $request->merge(['product_id' => $product->id]);

        ///Product categories
        $product->categories()->attach($request->category_ids);


        //VAT & Tax
        if ($request->tax_id) {
            $this->productTaxService->store($request->only([
                'tax_id', 'tax', 'tax_type', 'product_id'
            ]));
        }

        //Product Stock
        $this->productStockService->store($request->only([
            'colors_active', 'colors', 'choice_no', 'unit_price', 'sku', 'current_stock', 'product_id', 'food_meta'
        ]), $product);

        // Frequently Bought Products
        $this->frequentlyBoughtProductService->store($request->only([
            'product_id', 'frequently_bought_selection_type', 'fq_bought_product_ids', 'fq_bought_product_category_id'
        ]));

        // Product Translations
        $request->merge(['lang' => env('DEFAULT_LANGUAGE')]);
        ProductTranslation::create($request->only([
            'lang', 'name', 'unit', 'description', 'product_id'
        ]));

        return response()->json(['result' => true, 'message' => translate('Product has been inserted successfully'), 'data' => ['id' => $product->id, 'product' => $product->fresh()]], 201);
    }

    public function edit(Request $request, $id)
    {
        abort_unless($request->user()->user_type === 'seller', 403);

        if (auth()->user()->user_type != 'seller') {
            return $this->failed(translate('Unauthenticated User.'));
        }

        $product = Product::where('user_id', $request->user()->id)->with('stocks')->findOrFail($id);

        if (auth()->user()->id != $product->user_id) {
            return $this->failed(translate('This product is not yours.'));
        }
        $product->lang =  $request->lang == null ? env("DEFAULT_LANGUAGE") : $request->lang;

        return new ProductDetailsCollection($product);
    }

    public function update(ApiSellerProductRequest $request, Product $product)
    {
        abort_unless((int) $product->user_id === (int) $request->user()->id, 404);
        abort_unless(($product->listing_type ?: 'product') === ($request->user()->shop?->business_category ?: 'product'), 422, 'This listing does not belong to the shop business category.');
        if ($product->listing_type !== 'food') {
        //Product
        $product = $this->productService->update($request->except([
            '_token', 'sku', 'choice', 'tax_id', 'tax', 'tax_type', 'flash_deal_id', 'flash_discount', 'flash_discount_type'
        ]), $product);

        //Product Stock
        foreach ($product->stocks as $key => $stock) {
            $stock->delete();
        }
        $request->merge(['product_id' => $product->id]);

        //Product categories
        $product->categories()->sync($request->category_ids);

        //Product Stock
        $this->productStockService->store($request->only([
            'colors_active', 'colors', 'choice_no', 'unit_price', 'sku', 'current_stock', 'product_id', 'food_meta'
        ]), $product);

        // Frequently Bought Products
        $product->frequently_bought_products()->delete();
        $this->frequentlyBoughtProductService->store($request->only([
            'product_id', 'frequently_bought_selection_type', 'fq_bought_product_ids', 'fq_bought_product_category_id'
        ]));

        //VAT & Tax
        if ($request->tax_id) {
            ProductTax::where('product_id', $product->id)->delete();
            $request->merge(['product_id' => $product->id]);
            $this->productTaxService->store($request->only([
                'tax_id', 'tax', 'tax_type', 'product_id'
            ]));
        }

        // Product Translations
        ProductTranslation::updateOrCreate(
            $request->only([
                'lang', 'product_id'
            ]),
            $request->only([
                'name', 'unit', 'description'
            ])
        );

        return $this->success(translate('Product has been updated successfully'));
        }
        return \Illuminate\Support\Facades\DB::transaction(function () use ($request, $product) {
            $product = Product::where('user_id', auth()->id())->lockForUpdate()->findOrFail($product->id);
            $input = $request->validated();
            $fields = collect($input)->only(['name', 'description', 'unit', 'unit_price', 'min_qty', 'discount', 'discount_type', 'category_id', 'thumbnail_img', 'photos', 'cash_on_delivery'])->all();
            foreach (array_filter(array_merge([$input['thumbnail_img'] ?? null], explode(',', $input['photos'] ?? ''))) as $image) {
                abort_unless(\App\Models\Upload::whereKey($image)->where('user_id', auth()->id())->where('type', 'image')->exists(), 422, 'Choose your own uploaded images.');
            }
            if (isset($input['food_meta'])) $fields['food_meta'] = $this->productService->normalizeFoodMeta($input['food_meta'], $product->listing_type);
            // Admin-owned flags and approval are deliberately absent from the seller write set.
            $product->fill($fields); $product->save();
            if (array_key_exists('category_ids', $input)) $product->categories()->sync($input['category_ids']);
            if ($request->has('tags')) {
                $tags = $request->input('tags', []);
                $decoded = isset($tags[0]) ? json_decode($tags[0], true) : [];
                $product->tags = implode(',', is_array($decoded) ? array_column($decoded, 'value') : $tags); $product->save();
            }
            if (array_key_exists('current_stock', $input)) {
                abort_if($product->stocks()->count() > 1, 422, 'Update variant stock through the variant editor.');
                $stock = $product->stocks()->firstOrNew(['variant' => '']);
                $stock->qty = $input['current_stock']; $stock->price = $product->unit_price; $stock->save();
            } elseif (array_key_exists('unit_price', $input)) $product->stocks()->update(['price' => $product->unit_price]);
            if (isset($input['food_meta']) && ($input['food_meta']['stock_mode'] ?? null) === 'unlimited') $product->stocks()->update(['qty' => 999999]);
            $translated = collect($fields)->only(['name', 'unit', 'description'])->all();
            if ($translated) ProductTranslation::updateOrCreate(['product_id' => $product->id, 'lang' => $request->input('lang', config('app.locale'))], $translated);
            return response()->json(['result' => true, 'message' => 'Product has been updated successfully', 'data' => ['id' => $product->id]]);
        });
    }

    public function change_status(Request $request)
    {
        abort_unless($request->user()?->user_type === 'seller', 403);
        $request->validate(['id' => 'required|integer', 'status' => 'required|boolean']);
        if (addon_is_activated('seller_subscription')) {
            if (!seller_package_validity_check()) {
                return $this->failed(translate('Please upgrade your package'));
            }
        }

        $product = Product::where('user_id', auth()->user()->id)
            ->where('id', $request->id)
            ->update([
                'published' => $request->status
            ]);

        if ($product == 0) {
            return $this->failed(translate('This product is not yours'));
        }
        return ($request->status == 1) ?
            $this->success(translate('Product has been published successfully')) :
            $this->success(translate('Product has been unpublished successfully'));
    }

    public function change_featured_status(Request $request)
    {
        abort_unless($request->user()?->user_type === 'seller', 403);
        $request->validate(['id' => 'required|integer', 'featured_status' => 'required|boolean']);
        $product = Product::where('user_id', auth()->user()->id)
            ->where('id', $request->id)
            ->update([
                'seller_featured' => $request->featured_status
            ]);

        if ($product == 0) {
            return  $this->failed(translate('This product is not yours'));
        }

        return ($request->featured_status == 1) ?
            $this->success(translate('Product has been featured successfully')) :
            $this->success(translate('Product has been unfeatured successfully'));
    }

    public function duplicate($id)
    {
        $product = Product::where('user_id', auth()->id())->findOrFail($id);

        if (auth()->user()->id != $product->user_id) {
            return $this->failed(translate('This product is not yours'));
        }
        if (addon_is_activated('seller_subscription')) {
            if (!seller_package_validity_check(auth()->user()->id)) {
                return $this->failed(translate('Please upgrade your package'));
            }
        }

        //Product
        $product_new = (new ProductService)->product_duplicate_store($product);

        //Store in Product Stock Table
        (new ProductStockService)->product_duplicate_store($product->stocks, $product_new);

        //Store in Product Tax Table
        (new ProductTaxService)->product_duplicate_store($product->taxes, $product_new);

        // Product Categories
        foreach($product_new->product_categories as $product_category){
            ProductCategory::insert([
                'product_id' => $product_new->id,
                'category_id' => $product_category->category_id,
            ]);
        }

        // Frequently Bought Products
        $this->frequentlyBoughtProductService->product_duplicate_store($product->frequently_bought_products, $product_new);

        return $this->success(translate('Product has been duplicated successfully'));
    }

    public function destroy($id)
    {
        $product = Product::where('user_id', auth()->id())->findOrFail($id);

        if (auth()->user()->id != $product->user_id) {
            return $this->failed(translate('This product is not yours'));
        }

        $product->product_translations()->delete();
        $product->categories()->detach();
        $product->stocks()->delete();
        $product->taxes()->delete();
        $product->frequently_bought_products()->delete();
        $product->last_viewed_products()->delete();
        $product->flash_deal_products()->delete();
        deleteProductReview($product);
        if (Product::destroy($id)) {
            Cart::where('product_id', $id)->delete();

            return $this->success(translate('Product has been deleted successfully'));

            Artisan::call('view:clear');
            Artisan::call('cache:clear');
        }
    }

    public function bulkDestroy(Request $request)
    {
        abort_unless($request->user()?->user_type === 'seller', 403);
        $input = $request->validate(['ids' => 'required|array|min:1|max:100', 'ids.*' => 'required|integer|distinct']);
        return \Illuminate\Support\Facades\DB::transaction(function () use ($request, $input) {
            $products = Product::where('user_id', $request->user()->id)->whereIn('id', $input['ids'])->lockForUpdate()->get();
            abort_unless($products->count() === count($input['ids']), 404);
            foreach ($products as $product) $this->destroy($product->id);
            return response()->json(['result' => true, 'message' => 'Products deleted']);
        });
    }

    public function product_reviews()
    {
        $reviews = Review::orderBy('id', 'desc')
            ->join('products', 'reviews.product_id', '=', 'products.id')
            ->join('users', 'reviews.user_id', '=', 'users.id')
            ->where('products.user_id', auth()->user()->id)
            ->select('reviews.id', 'reviews.rating', 'reviews.comment', 'reviews.status', 'reviews.updated_at', 'products.name as product_name', 'users.id as user_id', 'users.name', 'users.avatar')
            ->distinct()
            ->paginate(10);

        return new ProductReviewCollection($reviews);
    }

    public function remainingUploads()
    {
        $remaining_uploads = (max(0, auth()->user()->shop->product_upload_limit - auth()->user()->products->count()));
        return response()->json([
            'ramaining_product' => $remaining_uploads,
        ]);
    }

    public function productSearch(Request $request){
        $products = (new ProductService)->product_search($request->all());
        return new ProductCollection($products);
    }
}
