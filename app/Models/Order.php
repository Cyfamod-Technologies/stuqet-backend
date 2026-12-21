<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Traits\PreventDemoModeChanges;

class Order extends Model
{
    use PreventDemoModeChanges;
    protected $casts = ['status_history' => 'array'];
    protected static function booted(): void
    {
        static::creating(function ($record) {
            if (!\Illuminate\Support\Facades\Schema::hasColumn($record->getTable(), 'shop_id') || $record->shop_id) return;
            $record->shop_id = app(\App\Support\SellerShopContext::class)->shopId
                ?? \App\Models\Shop::where('user_id', $record->seller_id)->orderBy('id')->value('id');
        });
        static::addGlobalScope('seller_platform', function ($q) {
            $context = app(\App\Support\SellerShopContext::class);
            if ($context->shopId) { $q->where('orders.shop_id', $context->shopId); }
        });

        static::updating(function ($order) {
            if ($order->isDirty('delivery_status') && \Illuminate\Support\Facades\Schema::hasColumn('orders', 'status_history')) {
                $history = $order->status_history ?? [];
                $history[] = ['status' => $order->delivery_status, 'label' => ucfirst(str_replace('_', ' ', $order->delivery_status)), 'at' => now()->toISOString()];
                $order->status_history = $history;
            }
        });
    }

    public function orderDetails()
    {
        return $this->hasMany(OrderDetail::class);
    }

    public function refund_requests()
    {
        return $this->hasMany(RefundRequest::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function shop()
    {
        return $this->belongsTo(Shop::class, 'shop_id');
    }

    public function getShopAttribute()
    {
        // A deleted explicitly linked shop must never redirect settlement to the other platform.
        if ($this->shop_id) return $this->getRelationValue('shop');
        return Shop::where('user_id', $this->seller_id)->orderBy('id')->first();
    }

    public function seller()
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    public function operatorUser()
    {
        return $this->belongsTo(User::class, 'operator');
    }

    public function pickup_point()
    {
        return $this->belongsTo(PickupPoint::class);
    }

    public function carrier()
    {
        return $this->belongsTo(Carrier::class);
    }

    public function affiliate_log()
    {
        return $this->hasMany(AffiliateLog::class);
    }

    public function club_point()
    {
        return $this->hasMany(ClubPoint::class);
    }

    public function delivery_boy()
    {
        return $this->belongsTo(User::class, 'assign_delivery_boy', 'id');
    }

    public function proxy_cart_reference_id()
    {
        return $this->hasMany(ProxyPayment::class)->select('reference_id');
    }

    public function commissionHistory()
    {
        return $this->hasOne(CommissionHistory::class);
    }
}
