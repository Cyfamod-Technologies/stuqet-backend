<?php

namespace App\Support;

use App\Models\Upload;
use Illuminate\Support\Facades\Storage;

/** Optional shop media must not use the web views' placeholder fallback. */
class ShopMedia
{
    public static function url($id): ?string
    {
        if (!$id) return null;
        $upload = Upload::find($id);
        if (!$upload) return null;
        if ($upload->external_link) return $upload->external_link;
        if (!$upload->file_name || !Storage::disk(config('filesystems.default'))->exists($upload->file_name)) return null;
        return my_asset($upload->file_name);
    }

    public static function sliders($ids): array
    {
        return array_values(array_filter(array_map(fn ($id) => self::url(trim($id)), explode(',', $ids ?? ''))));
    }
}
