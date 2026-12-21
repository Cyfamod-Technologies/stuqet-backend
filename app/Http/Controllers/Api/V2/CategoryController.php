<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Resources\V2\CategoryCollection;
use App\Models\BusinessSetting;
use App\Models\Category;
use Cache;

class CategoryController extends Controller
{

    public function index($parent_id = 0)
    {
        if (in_array(request('listing_type'), ['food', 'product', 'service'], true)) return new CategoryCollection(Category::where('listing_type', request('listing_type'))->where('digital', 0)->when(request('listing_type') === 'product', fn ($q) => $q->where('name', 'not like', 'Demo %'))->get());
        if (request()->has('parent_id') && request()->parent_id) {
            $category = Category::where('slug', request()->parent_id)->first();
            $parent_id = $category->id;
        }

        // return Cache::remember("app.categories-$parent_id", 86400, function () use ($parent_id) {
            return new CategoryCollection(Category::where('parent_id', $parent_id)->whereDigital(0)->get());
        // });
    }

    public function info($slug)
    {
        return new CategoryCollection(Category::where('slug', $slug)->when(request('listing_type'), fn ($q) => $q->where('listing_type', request('listing_type')))->get());
    }

    public function featured()
    {
        if (in_array(request('listing_type'), ['food', 'product', 'service'], true)) return $this->index();
        return Cache::remember('app.featured_categories', 86400, function () {
            return new CategoryCollection(Category::where('featured', 1)->get());
        });
    }

    public function home()
    {
        if (in_array(request('listing_type'), ['food', 'product', 'service'], true)) return $this->index();
        return Cache::remember('app.home_categories', 86400, function () {
            return new CategoryCollection(Category::whereIn('id', json_decode(get_setting('home_categories')))->get());
        });
    }

    public function top()
    {
        if (in_array(request('listing_type'), ['food', 'product', 'service'], true)) return $this->index();
        return Cache::remember('app.top_categories', 86400, function () {
            return new CategoryCollection(Category::whereIn('id', json_decode(get_setting('home_categories')))->limit(20)->get());
        });
    }
}
