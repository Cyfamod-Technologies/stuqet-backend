<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Traits\PreventDemoModeChanges;

class CommissionHistory extends Model
{
    protected static function booted(): void
    {
        static::addGlobalScope('seller_platform', function ($q) {
            $context = app(\App\Support\SellerShopContext::class);
            if ($context->shopId) { $q->whereHas('order'); }
        });
    }

    use PreventDemoModeChanges;

    public function order() {
        return $this->hasOne(Order::class, 'id', 'order_id');
    }
}
