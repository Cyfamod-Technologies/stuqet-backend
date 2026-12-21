<?php

namespace App\Http\Requests;

class ApiSellerProductRequest extends ProductRequest
{
    public function authorize()
    {
        return $this->user()?->user_type === 'seller';
    }

    protected function prepareForValidation()
    {
        $this->merge(['listing_type' => $this->input('listing_type') ?: $this->user()?->shop?->business_category ?: 'product']);
        $type = $this->input('listing_type') ?: $this->user()?->shop?->business_category;
        if ($type === 'product' && $this->input('button') === 'draft') {
            $this->merge([
                'name' => $this->input('name') ?: 'Untitled product', 'unit' => $this->input('unit') ?: 'Pc',
                'min_qty' => $this->input('min_qty') ?: 1, 'unit_price' => $this->input('unit_price') ?: 0,
                'current_stock' => $this->input('current_stock') ?: 0, 'category_ids' => $this->input('category_ids') ?: [],
                'category_id' => $this->input('category_id') ?: null,
            ]);
        }
        if ($type !== 'food') {
            return;
        }

        if ($this->route('product') && !$this->has('food_meta')) return;

        // The shared web service expects Tagify input. Mobile clients send strings.
        $tags = $this->input('tags') ?? [];
        if (is_array($tags) && count(array_filter($tags, 'is_string')) === count($tags) && (!isset($tags[0]) || !is_array(json_decode($tags[0], true)))) {
            $tags = [json_encode(array_map(fn ($tag) => ['value' => $tag], $tags))];
        }
        $this->merge([
            'listing_type' => 'food',
            ...(!$this->route('product') ? ['unit' => $this->input('unit', 'portion'), 'min_qty' => $this->input('min_qty', 1), 'button' => $this->input('button', 'publish')] : []),
            ...($this->has('tags') || !$this->route('product') ? ['tags' => $tags] : []),
        ]);
        if ($this->input('food_meta.stock_mode') === 'unlimited') {
            // Ignore stale quantity controls when switching away from limited stock.
            $this->merge(['current_stock' => null]);
        }
    }

    public function rules()
    {
        $rules = parent::rules();
        if ($this->input('listing_type') === 'product' && $this->input('button') === 'draft') {
            $rules['category_ids'] = 'present|array';
            $rules['category_id'] = 'nullable|integer|exists:categories,id';
            $rules['unit_price'] = 'required|numeric|min:0';
            $rules['discount'] = 'nullable|numeric|min:0';
        }

        $rules['listing_type'] = ['required', \Illuminate\Validation\Rule::in([$this->user()?->shop?->business_category ?: 'product'])];
        if ($this->input('listing_type') === 'food') {
            $rules['unit_price'] = 'required|numeric|gt:0';
            $rules['category_ids'] = 'required|array|min:1';
            $rules['category_ids.*'] = 'integer|exists:categories,id';
            $rules['tags'] = 'nullable|array';
            $rules['tags.*'] = 'string';
            $rules['food_meta.time_slots.*.start'] = 'required|date_format:H:i';
            $rules['food_meta.time_slots.*.end'] = 'required|date_format:H:i';
        }
        if ($this->route('product') && $this->input('listing_type') === 'food') {
            foreach (['name', 'category_ids', 'unit_price'] as $field) $rules[$field] = 'sometimes|'.$rules[$field];
            $rules['category_id'] = ['sometimes', 'integer', 'exists:categories,id'];
            if (!$this->has('food_meta')) foreach (array_keys($rules) as $field) if ($field === 'food_meta' || str_starts_with($field, 'food_meta.')) unset($rules[$field]);
            if (!$this->has('current_stock')) {
                unset($rules['current_stock']);
                $product = $this->route('product');
                if ($product instanceof \App\Models\Product && $this->input('food_meta.stock_mode') === 'limited' && ($product->food_meta['stock_mode'] ?? 'limited') !== 'limited') $rules['current_stock'] = 'required|integer|min:0';
            }
        }
        $rules['discount_type'] = 'sometimes|in:amount,percent';
        $rules['description'] = 'sometimes|nullable|string|max:20000';
        $rules['thumbnail_img'] = 'sometimes|nullable|integer';
        $rules['photos'] = ['sometimes', 'nullable', 'regex:/^\\d+(,\\d+)*$/'];
        $rules['cash_on_delivery'] = 'sometimes|boolean';
        return $rules;
    }
}
