<?php

namespace App\Http\Resources\V2;

use Illuminate\Http\Resources\Json\ResourceCollection;
use App\Utility\CategoryUtility;

class CategoryCollection extends ResourceCollection
{
    public function toArray($request)
    {
        return [
            'data' => $this->collection->map(function ($data) {
                $banner = '';
                if (uploaded_asset($data->banner)) {
                    $banner = uploaded_asset($data->banner);
                }
                $icon = '';
                if (uploaded_asset(uploaded_asset($data->icon))) {
                    $icon = uploaded_asset($data->icon);
                }
                return [
                    'id' => $data->id,
                    'slug' => $data->slug,
                    'name' => $data->getTranslation('name'),
                    'image' => uploaded_asset($data->banner ?: $data->icon),
                    'banner' => $banner,
                    'cover_image' => uploaded_asset($data->cover_image),
                    'icon' => $icon,
                    'products_count' => \App\Support\PublicProductQuery::apply(filter_products(\App\Models\Product::query()), request())->where(function ($q) use ($data) {
                        $ids = \App\Support\PublicProductQuery::categoryIds((string) $data->id);
                        $q->whereIn('category_id', $ids)->orWhereHas('categories', fn ($c) => $c->whereIn('categories.id', $ids));
                    })->count(),
                    'number_of_children' => CategoryUtility::get_immediate_children_count($data->id),
                    'links' => [
                        'products' => route('api.products.category', $data->id),
                        'sub_categories' => route('subCategories.index', $data->id)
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
