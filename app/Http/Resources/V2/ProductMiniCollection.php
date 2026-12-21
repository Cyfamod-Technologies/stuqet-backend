<?php

namespace App\Http\Resources\V2;

use Illuminate\Http\Resources\Json\ResourceCollection;

class ProductMiniCollection extends ResourceCollection
{
    public function toArray($request)
    {
        return [
            'data' => $this->collection->map(function ($data) {
                $wholesale_product =
                    ($data->wholesale_product == 1) ? true : false;
                return array_merge(\App\Support\PublicProductQuery::summary($data), [
                    'id' => $data->id,
                    'slug' => $data->slug,
                    'name' => $data->getTranslation('name'),
                    'in_stock' => $data->stocks->sum('qty') > 0,
                    'has_options' => (bool) $data->variant_product,
                    'shop_name' => $data->seller_shop?->name,
                    'shop_slug' => $data->seller_shop?->slug,
                    'shop_logo' => \App\Support\ShopMedia::url($data->seller_shop?->logo),
                    'shop_verified' => (bool) $data->seller_shop?->verification_status,
                    'category_slug' => $data->main_category?->slug,
                    'school_name' => ($data->school ?? $data->seller_shop?->school)?->name,
                    'school_code' => ($data->school ?? $data->seller_shop?->school)?->code,
                    'category_id' => $data->category_id,
                    'category_name' => $data->main_category?->name,
                    'listing_type' => $data->listing_type,
                    'food_meta' => $data->food_meta,
                    'food_availability' => app(\App\Support\FoodAvailability::class)->forProduct($data),
                    'slug' => $data->slug,
                    'thumbnail_image' => uploaded_asset($data->thumbnail_img),
                    'has_discount' => home_base_price($data, false) != home_discounted_base_price($data, false),
                    'discount' => "-" . discount_in_percentage($data) . "%",
                    'stroked_price' => home_base_price($data),
                    'main_price' => home_discounted_base_price($data),
                    'rating' => (float) $data->rating,
                    'review_count' => $data->reviews->count(),
                    'sales' => (int) $data->num_of_sale,
                    'is_wholesale' => $wholesale_product,
                    'links' => [
                        'details' => route('products.show', $data->id),
                    ]
                ]);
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
