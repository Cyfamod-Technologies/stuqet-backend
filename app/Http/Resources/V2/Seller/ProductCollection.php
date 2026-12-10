<?php

namespace App\Http\Resources\V2\Seller;

use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductCollection extends ResourceCollection
{
    /**
     * Transform the resource collection into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {

        return [
            'data' => $this->collection->map(function ($data) {
                // ResourceCollection may infer ProductResource for each item.
                $data = $data instanceof JsonResource ? $data->resource : $data;
                $qty = 0;
                foreach ($data->stocks as $key => $stock) {
                    $qty += $stock->qty;
                }
                return [
                    'id' => $data->id,
                    'name' => $data->name,
                    'approved' => (bool) $data->approved,
                    'num_of_sale' => (int) $data->num_of_sale,
                    'listing_type' => $data->listing_type,
                    'food_meta' => $data->food_meta,
                    'food_availability' => app(\App\Support\FoodAvailability::class)->forProduct($data),
                    'thumbnail_img' => uploaded_asset($data->thumbnail_img),
                    'price' => format_price($data->unit_price),
                    'current_stock' => $qty,
                    'status' => $data->published == 0 ? false : true,
                    'category' => $data->main_category ? $data->main_category->getTranslation('name') : "",
                    'featured' => $data->seller_featured == 0 ? false : true,
                ];
            }),

        ];
    }
}
