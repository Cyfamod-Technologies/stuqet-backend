<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Traits\PreventDemoModeChanges;

class OrderDetail extends Model
{
    protected static function booted(): void
    {
        static::addGlobalScope('seller_platform', function ($q) {
            $context = app(\App\Support\SellerShopContext::class);
            if ($context->shopId) { $q->whereHas('order'); }
        });
    }

    use PreventDemoModeChanges;
    protected $casts = ['food_selection' => 'array'];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function pickup_point()
    {
        return $this->belongsTo(PickupPoint::class);
    }

    public function refund_request()
    {
        return $this->hasOne(RefundRequest::class);
    }

    public function affiliate_log()
    {
        return $this->hasMany(AffiliateLog::class);
    }
}
