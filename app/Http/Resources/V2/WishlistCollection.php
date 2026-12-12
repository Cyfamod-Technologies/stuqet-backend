<?php

namespace App\Http\Resources\V2;

use Illuminate\Http\Resources\Json\ResourceCollection;

class WishlistCollection extends ResourceCollection
{
    public function toArray($request)
    {
        return [
            'data' => $this->collection->map(function($data) {
                return [
                    'id' => (integer) $data->id,
                    'product' => [
                        'listing_type' => $data->product->listing_type,
                        'food_meta' => $data->product->food_meta,
                        'food_availability' => app(\App\Support\FoodAvailability::class)->forProduct($data->product),
                        'id' => $data->product->id,
                        'name' => $data->product->name,
                        'slug' => $data->product->slug,
                        'thumbnail_image' => uploaded_asset($data->product->thumbnail_img),
                        'base_price' => format_price(home_discounted_base_price($data->product, false)) ,
                        'rating' => (double) $data->product->rating,
                        'stroked_price' => format_price(home_base_price($data->product, false)),
                        'review_count' => $data->product->reviews->where('status', 1)->count(),
                        'shop_name' => $data->product->user?->shop?->name,
                        'shop_slug' => $data->product->user?->shop?->slug,
                        'shop_logo' => $data->product->user?->shop ? uploaded_asset($data->product->user->shop->logo) : null,
                        'school_name' => $data->product->user?->shop?->school?->name,
                        'school_code' => $data->product->user?->shop?->school?->code,
                        'in_stock' => (bool) $data->product->digital || $data->product->stocks->sum('qty') > 0,
                        'has_options' => count(json_decode($data->product->choice_options ?? '[]', true) ?: []) > 0 || count(json_decode($data->product->colors ?? '[]', true) ?: []) > 0,
                    ]
                ];
            })
        ];
    }

    public function with($request)
    {
        return [
            'success' => true,
            'status' => 200
        ];
    }
}
