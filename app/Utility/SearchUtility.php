<?php

namespace App\Utility;

use App\Models\Search;

class SearchUtility
{
    public static function store($query)
    {
        $query = trim((string) $query);
        if (mb_strlen($query) < 3 || mb_strlen($query) > 255) return;
        $scope = ['query' => $query, 'listing_type' => in_array(request('listing_type'), ['food', 'product', 'service'], true) ? request('listing_type') : 'product',
            'school_id' => filter_var(request('school_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null];
        $search = Search::where($scope)->first();
        if ($search) $search->increment('count');
        else { $search = new Search; $search->forceFill($scope + ['count' => 1])->save(); }
    }
}
