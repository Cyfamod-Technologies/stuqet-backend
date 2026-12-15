<?php

namespace App\Http\Resources\V2;

use Illuminate\Http\Resources\Json\JsonResource;

/** Public storefront fields only; authenticated seller settings use their own resource. */
class ShopPublicResource extends JsonResource
{
    public function toArray($request)
    {
        $school = $this->school;
        $info = json_decode($this->business_info ?? '{}', true) ?: [];
        $food = $info['food_settings'] ?? [];
        $metadata = \App\Models\Product::without(['product_translations', 'taxes', 'thumbnail', 'school'])->where('user_id', $this->user_id)->where('listing_type', 'food')->where('published', 1)->get(['food_meta']);
        $modes = []; $prep = [];
        foreach ($metadata as $product) { $meta = $product->food_meta ?? []; $modes = array_merge($modes, $meta['delivery_options'] ?? []); if (!empty($meta['prep_time_value'])) $prep[] = (int) $meta['prep_time_value'] * (($meta['prep_time_unit'] ?? 'minutes') === 'hours' ? 60 : 1); }
        return [
            'id' => $this->id, 'slug' => $this->slug, 'name' => $this->name,
            'logo' => \App\Support\ShopMedia::url($this->logo), 'sliders' => \App\Support\ShopMedia::sliders($this->sliders),
            'cover' => \App\Support\ShopMedia::sliders($this->sliders)[0] ?? null,
            'address' => $this->address ?? '', 'description' => $this->meta_description ?? '',
            'rating' => (float) $this->rating, 'review_count' => (int) $this->num_of_reviews,
            'verified' => (bool) $this->verification_status, 'business_category' => $this->business_category,
            'school' => $school ? ['id' => $school->id, 'name' => $school->name, 'code' => $school->code] : null,
            'followers' => (int) ($this->followers_count ?? 0), 'is_following' => (bool) $this->is_following,
            'products_count' => (int) ($this->products_count ?? 0),
            'is_open' => (bool) ($food['accepting_orders'] ?? true),
            'opening_hours' => $food['opening_hours'] ?? [], 'opens_label' => null,
            'delivery_fee' => (float) $this->shipping_cost, 'min_order' => (float) ($food['min_order'] ?? 0),
            'eta_minutes' => null, 'prep_minutes' => $prep ? min($prep) : null,
            'modes' => array_values(array_unique($modes)),
            'plates_enabled' => false,
        ];
    }
}
