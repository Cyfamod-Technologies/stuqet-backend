<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Traits\PreventDemoModeChanges;

class Payment extends Model
{
    protected static function booted(): void
    {
        static::creating(function ($record) {
            if (!\Illuminate\Support\Facades\Schema::hasColumn($record->getTable(), 'shop_id') || $record->shop_id) return;
            $record->shop_id = app(\App\Support\SellerShopContext::class)->shopId
                ?? \App\Models\Shop::where('user_id', $record->seller_id)->orderBy('id')->value('id');
        });
        static::addGlobalScope('seller_platform', function ($q) {
            $context = app(\App\Support\SellerShopContext::class);
            if ($context->shopId) { $q->where('payments.shop_id', $context->shopId); }
        });
    }

    use PreventDemoModeChanges;

    //
}
