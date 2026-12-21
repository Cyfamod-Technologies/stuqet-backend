<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Resources\V2\WishlistCollection;
use App\Models\Wishlist;
use App\Models\Product;
use Illuminate\Http\Request;

class WishlistController extends Controller
{

    public function index()
    {
        $query = get_wishlists()->with(['product.stocks', 'product.user.shop.school', 'product.reviews'])->whereHas('product');
        if (in_array(request('listing_type'), ['food', 'product'], true)) $query->whereHas('product', fn ($q) => $q->where('listing_type', request('listing_type')));
        return new WishlistCollection(request()->has('per_page') || request('listing_type') === 'food' ? $query->paginate(min(50, max(1, (int) request('per_page', 20)))) : $query->get());
    }

    public function toggle($id)
    {
        $product = Product::findOrFail($id);
        return \Illuminate\Support\Facades\DB::transaction(function () use ($product) {
            \App\Models\User::whereKey(auth()->id())->lockForUpdate()->firstOrFail();
            return Wishlist::where('user_id', auth()->id())->where('product_id', $product->id)->exists() ? $this->remove($product->slug) : $this->add($product->slug);
        });
    }

    public function add($slug)
    {
        $product = Product::where('slug', $slug)->firstOrFail();
        $wishlist = Wishlist::where('product_id', $product->id)->where('user_id', auth()->user()->id)->first();
        if ($wishlist != null) {
            return response()->json([
                'message' => translate('Product present in wishlist'),
                'is_in_wishlist' => true,
                'product_id' => (integer)$product->id,
                'product_slug' => $product->slug,
                'wishlist_id' => $wishlist->id
            ], 200);
        } else {
            $wishlist = Wishlist::create(
                ['user_id' =>auth()->user()->id, 'product_id' =>$product->id]
            );

            return response()->json([
                'message' => translate('Product added to wishlist'),
                'is_in_wishlist' => true,
               'product_id' => (integer)$product->id,
                'product_slug' => $product->slug,
                'wishlist_id' => $wishlist->id
            ], 200);
        }
    }

    public function remove($slug)
    {
        $product = Product::where('slug', $slug)->firstOrFail();
        $wishlist = Wishlist::where('product_id', $product->id)->where('user_id',  auth()->user()->id)->first();
        if ($wishlist == null) {
            return response()->json([
                'message' => translate('Product in not in wishlist'),
                'is_in_wishlist' => false,
                'product_id' => (integer)$product->id,
                'product_slug' => $product->slug
            ], 200);
        } else {
            Wishlist::where('product_id' , $product->id)->where( 'user_id' , auth()->user()->id)->delete();
            return response()->json([
                'message' => translate('Product is removed from wishlist'),
                'is_in_wishlist' => false,
                'product_id' => (integer)$product->id,
                'product_slug' => $product->slug
            ], 200);
        }
    }

    public function isProductInWishlist($slug)
    {
        $product = Product::where('slug', $slug)->firstOrFail();

        $wishlist = Wishlist::where('product_id', $product->id)->where('user_id',  auth()->user()->id)->first();

        if ($wishlist != null) {
            return response()->json([
                'message' => translate('Product present in wishlist'),
                'is_in_wishlist' => true,
                'product_id' => (integer)$product->id,
                'wishlist_id' => $wishlist->id
            ], 200);
        }else{
            return response()->json([
                'message' => translate('Product is not present in wishlist'),
                'is_in_wishlist' => false,
                'product_id' => (integer)$product->id,
                'wishlist_id' => $wishlist?->id
            ], 200);
        }
       
    }
}