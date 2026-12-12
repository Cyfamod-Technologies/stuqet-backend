<?php

namespace App\Http\Resources\V2;

use Illuminate\Http\Resources\Json\JsonResource;

class FollowSellerResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        return [
            'products_count' => $this->shop->user->products()->where('published', 1)->count(),
            'followers' => $this->shop->followers()->count(),
            'verified' => (bool) $this->shop->verification_status,
            'shop' => new ShopPublicResource($this->shop),
            'business_category' => $this->shop->business_category,
            'shop_id' => $this->shop->id,
            'shop_slug' => $this->shop->slug,
            'shop_name' => $this->shop->name,
            'shop_url' => $this->shop->slug,
            'shop_rating' => $this->shop->rating,
            'shop_num_of_reviews' => $this->shop->num_of_reviews,
            'shop_logo' => uploaded_asset($this->shop->logo),
        ];
    }
}
