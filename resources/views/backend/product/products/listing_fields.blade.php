@php
    $adminListingType = old('listing_type', $product->listing_type ?? 'product');
@endphp
<div class="card p-3">
    <label for="admin-listing-type">{{ translate('Listing Type') }}</label>
    <select name="listing_type" id="admin-listing-type" class="form-control">
        @foreach(['product' => 'Product', 'food' => 'Food', 'service' => 'Service'] as $value => $label)
            <option value="{{ $value }}" @selected($adminListingType === $value)>{{ translate($label) }}</option>
        @endforeach
    </select>
</div>
<div id="admin-food-fields">
    @if(!isset($product))
        <div class="card p-3">
            <label for="food-seller-owner">{{ translate('Food Seller') }}</label>
            <select name="seller_user_id" id="food-seller-owner" class="form-control" required>
                <option value="">{{ translate('Choose a food seller') }}</option>
                @foreach(\App\Models\Shop::where('business_category', 'food')->whereHas('user', fn ($q) => $q->where('user_type', 'seller')->where('banned', 0))->get() as $foodShop)
                    <option value="{{ $foodShop->user_id }}" @selected((string) old('seller_user_id') === (string) $foodShop->user_id)>{{ $foodShop->name }} ({{ $foodShop->user->email }})</option>
                @endforeach
            </select>
        </div>
    @endif

    @include('seller.product.products.partials.food_fields', [
        'foodMeta' => $product->food_meta ?? [],
        'descriptionValue' => $product->description ?? '',
        'unitPriceValue' => $product->unit_price ?? 0,
        'currentStockValue' => $product->current_stock ?? 0,
        'skuValue' => isset($product) ? $product->stocks->first()?->sku : '',
        'discountValue' => $product->discount ?? 0,
        'discountTypeValue' => $product->discount_type ?? 'amount',
    ])
</div>
<div id="admin-service-fields">
    <div class="card p-3">
        <label for="admin-service-type">{{ translate('Service Type') }}</label>
        <select id="admin-service-type" name="service_meta[service_type]" class="form-control" required>
            @foreach(['consultation', 'one_time', 'recurring', 'installation', 'repair_maintenance', 'training_coaching', 'custom', 'on_site', 'remote_virtual', 'package', 'subscription', 'emergency'] as $serviceType)
                <option value="{{ $serviceType }}" @selected(old('service_meta.service_type', data_get($product->service_meta ?? [], 'service_type', 'one_time')) === $serviceType)>{{ translate(ucwords(str_replace('_', ' ', $serviceType))) }}</option>
            @endforeach
        </select>
    </div>
    @include('seller.product.products.partials.service_fields', [
        'serviceMeta' => $product->service_meta ?? [],
        'descriptionValue' => $product->description ?? '',
        'unitPriceValue' => $product->unit_price ?? 0,
        'currentStockValue' => $product->current_stock ?? 0,
    ])
</div>
