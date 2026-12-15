<div class="form-group row">
    <label class="col-md-3 col-from-label" for="category-listing-type">{{ translate('Listing Type') }}</label>
    <div class="col-md-9">
        <select id="category-listing-type" class="form-control" name="listing_type" required>
            @foreach(['product' => 'Product', 'food' => 'Food', 'service' => 'Service'] as $value => $label)
                <option value="{{ $value }}" @selected(old('listing_type', $category->listing_type ?? 'product') === $value)>{{ translate($label) }}</option>
            @endforeach
        </select>
    </div>
</div>
