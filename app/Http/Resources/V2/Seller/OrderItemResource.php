<?php

namespace App\Http\Resources\V2\Seller;

use Illuminate\Http\Resources\Json\JsonResource;

class OrderItemResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        $description = $this->quantity;
        if($this->variation) {
            $description = $this->quantity. ' x '. $this->variation;
        }
        return [
            'image' => $this->product?->thumbnail_img ? uploaded_asset($this->product->thumbnail_img) : null,
            'name' => optional($this->product)->name,
            'description' => $description,
            'food_selection' => $this->food_selection,
            'handling_tags' => $this->product?->food_meta['handling_tags'] ?? [],
            'delivery_status' => $this->delivery_status,
            'price' => format_price($this->price),
        ];

    
    }
}
