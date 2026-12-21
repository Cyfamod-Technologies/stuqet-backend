<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Traits\PreventDemoModeChanges;

class SellerWithdrawRequest extends Model
{
    protected static function booted(): void
    {
        static::creating(function ($record) {
            if (!\Illuminate\Support\Facades\Schema::hasColumn($record->getTable(), 'shop_id') || $record->shop_id) return;
            $record->shop_id = app(\App\Support\SellerShopContext::class)->shopId
                ?? \App\Models\Shop::where('user_id', $record->user_id)->orderBy('id')->value('id');
        });
        static::addGlobalScope('seller_platform', function ($q) {
            $context = app(\App\Support\SellerShopContext::class);
            if ($context->shopId) { $q->where('seller_withdraw_requests.shop_id', $context->shopId); }
        });
    }

    use PreventDemoModeChanges;

    public function user()
    {
        return $this->belongsTo(User::class);
    }
    public function shop()
    {
        return $this->belongsTo(Shop::class);
    }
}
