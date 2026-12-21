<?php

namespace App\Http\Controllers\Api\V2;

use App\Models\Page;

class StorefrontContentController extends Controller
{
    public function show(string $page)
    {
        $types = [
            'terms' => ['terms_conditions_page', 'terms-and-conditions'],
            'privacy' => ['privacy_policy_page', 'privacy-policy'],
            'returns' => ['return_policy_page', 'return-policy'],
            'seller-terms' => ['seller_policy_page', 'seller-policy'],
            'support' => ['support_policy_page', 'support-policy'],
            'about' => ['about_us_page', 'about-us'],
        ];
        abort_unless(isset($types[$page]), 404);
        [$type, $slug] = $types[$page];
        $record = Page::where('type', $type)->orWhere('slug', $slug)->first();
        $config = \HTMLPurifier_Config::createDefault();
        $config->set('Cache.DefinitionImpl', null);
        $content = $record?->getTranslation('content') ?? '';
        return response()->json(['data' => ['title' => $record?->getTranslation('title') ?? '',
            'content' => (new \HTMLPurifier($config))->purify($content), 'published' => filled(strip_tags($content))]]);
    }
}
